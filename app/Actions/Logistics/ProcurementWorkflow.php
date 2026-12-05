<?php

namespace App\Actions\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticDocumentLine;
use App\Models\User;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\InventoryLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pemasukan barang (PRD 10.2): permintaan pengadaan → PO → penerimaan →
 * pemeriksaan (karantina) → posting ke kartu stok.
 */
class ProcurementWorkflow
{
    use GuardsDocuments;

    public function __construct(protected DocumentBook $book, protected InventoryLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function requestPurchase(array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(fn () => $this->book->create('purchase_request', [
            ...$data, 'requester_id' => $actor->id,
        ], $lines, $actor, 'submitted'), 3);
    }

    public function decidePurchaseRequest(LogisticDocument $document, User $actor, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($document, $actor, $approve, $note): void {
            $document = $this->locked($document, 'purchase_request', ['submitted']);
            $this->assertNotSelf($document, $actor, 'menyetujui permintaan pengadaan');

            if (! $approve && blank($note)) {
                throw ValidationException::withMessages(['reason' => 'Alasan penolakan wajib diisi.']);
            }

            $this->book->transition($document, $approve ? 'approved' : 'rejected', $approve ? 'approved' : 'rejected', $actor, $note, [
                'approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function savePurchaseOrder(?LogisticDocument $order, array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(function () use ($order, $data, $lines, $actor): LogisticDocument {
            if (! empty($data['parent_id'])) {
                $request = LogisticDocument::query()->lockForUpdate()->findOrFail($data['parent_id']);

                if ($request->type !== 'purchase_request' || ! in_array($request->status, ['approved', 'ordered'], true)) {
                    throw ValidationException::withMessages(['parent_id' => 'PO hanya dapat dibuat dari permintaan pengadaan yang sudah disetujui.']);
                }
            }

            if ($order === null) {
                return $this->book->create('purchase_order', $data, $lines, $actor, 'draft');
            }

            $order = $this->locked($order, 'purchase_order', ['draft']);
            $order->forceFill($data)->save();
            $this->book->replaceLines($order, $lines);
            $this->book->event($order, 'updated', null, $actor);

            return $order;
        }, 3);
    }

    public function issuePurchaseOrder(LogisticDocument $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $order = $this->locked($order, 'purchase_order', ['draft']);

            if (! $order->vendor_id) {
                throw ValidationException::withMessages(['vendor_id' => 'Vendor wajib dipilih sebelum PO diterbitkan.']);
            }

            $this->book->transition($order, 'issued', 'issued', $actor, null, ['approved_at' => now(), 'approved_by' => $actor->id]);

            if ($order->parent_id) {
                $request = LogisticDocument::query()->lockForUpdate()->find($order->parent_id);

                if ($request?->status === 'approved') {
                    $this->book->transition($request, 'ordered', 'ordered', $actor, "PO {$order->number}");
                }
            }
        });
    }

    public function cancelPurchaseOrder(LogisticDocument $order, User $actor, string $reason): void
    {
        DB::transaction(function () use ($order, $actor, $reason): void {
            $order = $this->locked($order, 'purchase_order', ['draft', 'issued', 'partial']);

            if ($order->children()->where('type', 'goods_receipt')->whereIn('status', ['inspection', 'posted'])->exists()) {
                throw ValidationException::withMessages(['reason' => 'PO sudah memiliki penerimaan. Tutup PO setelah penerimaan selesai, atau reversal penerimaannya lebih dulu.']);
            }

            $this->book->transition($order, 'cancelled', 'cancelled', $actor, $reason, ['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
        });
    }

    /**
     * Penerimaan masuk status "menunggu pemeriksaan" (karantina): belum menambah stok.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function receive(array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(function () use ($data, $lines, $actor): LogisticDocument {
            if (! empty($data['parent_id'])) {
                $order = LogisticDocument::query()->lockForUpdate()->findOrFail($data['parent_id']);

                if ($order->type !== 'purchase_order' || ! in_array($order->status, ['issued', 'partial'], true)) {
                    throw ValidationException::withMessages(['parent_id' => 'Penerimaan hanya untuk PO yang sudah diterbitkan dan belum selesai.']);
                }

                $data['vendor_id'] = $order->vendor_id;
                $remaining = $this->remainingByLine($order);

                foreach ($lines as $index => $line) {
                    $source = $line['source_line_id'] ?? null;

                    if ($source === null || ! array_key_exists($source, $remaining) || $remaining[$source]['item_id'] !== (int) $line['item_id']) {
                        throw ValidationException::withMessages(["lines.{$index}.item_id" => 'Barang tidak ada di PO ini.']);
                    }

                    $remaining[$source]['qty'] = round($remaining[$source]['qty'] - (float) $line['quantity'], 3);

                    if ($remaining[$source]['qty'] < -0.0005) {
                        throw ValidationException::withMessages(["lines.{$index}.quantity" => 'Jumlah melebihi sisa pesanan PO. Kelebihan kirim dicatat sebagai penerimaan tanpa PO atau dikembalikan.']);
                    }
                }
            }

            return $this->book->create('goods_receipt', $data, $lines, $actor, 'inspection');
        }, 3);
    }

    /**
     * Pemeriksaan jumlah, kondisi, spesifikasi, batch/kedaluwarsa, dan dokumen.
     * Hanya jumlah yang diterima yang menambah kartu stok.
     *
     * @param  array<int, array{accepted: float|int|string, rejected: float|int|string, reason?: string|null}>  $results  per id baris
     */
    public function inspect(LogisticDocument $receipt, array $results, User $actor, ?string $note): void
    {
        DB::transaction(function () use ($receipt, $results, $actor, $note): void {
            $receipt = $this->locked($receipt, 'goods_receipt', ['inspection']);

            if (config('udd.logistics.separate_inspection', true)) {
                $this->assertNotSelf($receipt, $actor, 'memeriksa penerimaan yang dicatatnya sendiri');
            }

            $entries = [];
            $accepted = 0.0;
            $received = 0.0;
            $acceptedValue = 0.0;

            foreach ($receipt->lines()->with('item')->get() as $index => $line) {
                $result = $results[$line->id] ?? null;

                if ($result === null) {
                    throw ValidationException::withMessages(["results.{$line->id}.accepted" => "Hasil pemeriksaan {$line->item->name} wajib diisi."]);
                }

                $ok = round((float) $result['accepted'], 3);
                $bad = round((float) $result['rejected'], 3);

                if ($ok < 0 || $bad < 0 || abs($ok + $bad - (float) $line->quantity) > 0.0005) {
                    throw ValidationException::withMessages(["results.{$line->id}.accepted" => "Jumlah diterima + ditolak {$line->item->name} harus sama dengan jumlah datang."]);
                }

                if ($bad > 0 && blank($result['reason'] ?? null)) {
                    throw ValidationException::withMessages(["results.{$line->id}.reason" => "Alasan penolakan {$line->item->name} wajib diisi."]);
                }

                $line->forceFill(['accepted_quantity' => $ok, 'rejected_quantity' => $bad, 'reject_reason' => $bad > 0 ? $result['reason'] : null])->save();
                $accepted += $ok;
                $received += (float) $line->quantity;
                $acceptedValue += $ok * (float) ($line->unit_price ?? 0);

                if ($ok > 0) {
                    $entries[] = [
                        'item_id' => $line->logistic_item_id, 'warehouse_id' => $receipt->warehouse_id, 'quantity' => $ok, 'type' => 'goods_receipt',
                        'line_id' => $line->id, 'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date, 'serial_no' => $line->serial_no,
                        'unit_cost' => $line->unit_price,
                    ];
                }
            }

            $result = $accepted <= 0 ? 'rejected' : (abs($accepted - $received) < 0.0005 ? 'full' : 'partial');
            $this->book->event($receipt, 'inspected', $note, $actor);

            if ($entries !== []) {
                $this->ledger->post($receipt, $entries, $actor);
            }

            $this->book->transition($receipt, $result === 'rejected' ? 'rejected' : 'posted', $result === 'rejected' ? 'rejected' : 'posted', $actor, $note, [
                // Nilai penerimaan = barang yang lolos pemeriksaan.
                'total_amount' => round($acceptedValue, 2), 'receipt_result' => $result, 'approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note,
                'posted_at' => $entries ? now() : null, 'posted_by' => $entries ? $actor->id : null,
            ]);

            if ($receipt->parent_id) {
                $this->refreshOrderStatus(LogisticDocument::query()->lockForUpdate()->findOrFail($receipt->parent_id), $actor);
            }
        });
    }

    /**
     * Sisa pesanan per baris PO (jumlah pesan − diterima/diperiksa yang belum ditolak).
     *
     * @return array<int, array{item_id: int, qty: float}>
     */
    public function remainingByLine(LogisticDocument $order, ?int $exceptReceiptId = null): array
    {
        $remaining = [];

        foreach ($order->lines()->get() as $line) {
            $taken = LogisticDocumentLine::query()->where('source_line_id', $line->id)
                ->whereHas('document', fn ($q) => $q->where('type', 'goods_receipt')->whereIn('status', ['inspection', 'posted'])
                    ->when($exceptReceiptId, fn ($q) => $q->whereKeyNot($exceptReceiptId)))
                ->get()
                ->sum(fn (LogisticDocumentLine $received) => $received->accepted_quantity !== null ? (float) $received->accepted_quantity : (float) $received->quantity);

            $remaining[$line->id] = ['item_id' => $line->logistic_item_id, 'qty' => round((float) $line->quantity - $taken, 3)];
        }

        return $remaining;
    }

    public function refreshOrderStatus(LogisticDocument $order, User $actor): void
    {
        if (! in_array($order->status, ['issued', 'partial', 'completed'], true)) {
            return;
        }

        $remaining = collect($this->remainingByLine($order));
        $ordered = (float) $order->lines()->sum('quantity');
        $open = $remaining->sum(fn (array $line) => max(0, $line['qty']));
        $status = $open < 0.0005 ? 'completed' : ($open < $ordered - 0.0005 ? 'partial' : 'issued');

        if ($status !== $order->status) {
            $this->book->transition($order, $status, $status === 'completed' ? 'posted' : 'updated', $actor, 'Status mengikuti penerimaan barang');
        }
    }
}
