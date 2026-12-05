<?php

namespace App\Actions\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticDocumentLine;
use App\Models\LogisticStockLot;
use App\Models\User;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\InventoryLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer antar-gudang, retur vendor/unit, barang rusak/hilang/kedaluwarsa,
 * dan reversal dokumen yang sudah diposting (PRD 10.4, 10.5).
 */
class StockTransactionWorkflow
{
    use GuardsDocuments;

    public function __construct(protected DocumentBook $book, protected InventoryLedger $ledger, protected ProcurementWorkflow $procurement) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function transfer(array $data, array $lines, User $actor): LogisticDocument
    {
        if ((int) $data['warehouse_id'] === (int) $data['target_warehouse_id']) {
            throw ValidationException::withMessages(['target_warehouse_id' => 'Gudang tujuan harus berbeda dari gudang asal.']);
        }

        return DB::transaction(function () use ($data, $lines, $actor): LogisticDocument {
            $document = $this->book->create('transfer', $data, $this->withoutLot($lines), $actor, 'posted');
            $entries = [];

            foreach ($document->lines()->get() as $index => $line) {
                // Keluar dari lot asal, masuk ke lot yang sama di gudang tujuan.
                $source = $this->sourceLot($lines[$index]['lot_id'] ?? null, $line, (int) $data['warehouse_id'], $index);

                if ($source) {
                    $entries[] = ['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['warehouse_id'], 'quantity' => -(float) $line->quantity, 'type' => 'transfer_out', 'line_id' => $line->id, 'lot_id' => $source->id];
                    $entries[] = ['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['target_warehouse_id'], 'quantity' => (float) $line->quantity, 'type' => 'transfer_in', 'line_id' => $line->id,
                        'batch_no' => $source->batch_no, 'expiry_date' => $source->expiry_date, 'serial_no' => $source->serial_no];
                } else {
                    // Tanpa lot dipilih: alokasi FEFO, lalu salin lot hasil alokasi ke gudang tujuan.
                    $out = $this->ledger->post($document, [['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['warehouse_id'], 'quantity' => -(float) $line->quantity, 'type' => 'transfer_out', 'line_id' => $line->id]], $actor);

                    foreach ($out as $movement) {
                        $lot = $movement->lot;
                        $entries[] = ['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['target_warehouse_id'], 'quantity' => -(float) $movement->quantity, 'type' => 'transfer_in', 'line_id' => $line->id,
                            'batch_no' => $lot->batch_no, 'expiry_date' => $lot->expiry_date, 'serial_no' => $lot->serial_no];
                    }
                }
            }

            $this->ledger->post($document, $entries, $actor);
            $this->markPosted($document, $actor);

            return $document;
        }, 3);
    }

    /**
     * Retur ke vendor (keluar) atau retur dari unit (masuk).
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function returnStock(string $type, array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(function () use ($type, $data, $lines, $actor): LogisticDocument {
            $document = $this->book->create($type, $data, $this->withoutLot($lines), $actor, 'posted');
            $entries = [];

            foreach ($document->lines()->get() as $index => $line) {
                $entries[] = $type === 'vendor_return'
                    ? ['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['warehouse_id'], 'quantity' => -(float) $line->quantity, 'type' => $type, 'line_id' => $line->id, 'lot_id' => $lines[$index]['lot_id'] ?? null]
                    : ['item_id' => $line->logistic_item_id, 'warehouse_id' => $data['warehouse_id'], 'quantity' => (float) $line->quantity, 'type' => $type, 'line_id' => $line->id,
                        'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date, 'serial_no' => $line->serial_no, 'note' => $line->condition === 'damaged' ? 'Kondisi rusak' : null];
            }

            $this->ledger->post($document, $entries, $actor);
            $this->markPosted($document, $actor);

            return $document;
        }, 3);
    }

    /**
     * Barang rusak/hilang/kedaluwarsa: diajukan lalu disahkan pejabat lain.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function submitWriteoff(array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(function () use ($data, $lines, $actor): LogisticDocument {
            $document = $this->book->create('writeoff', $data, $this->withoutLot($lines), $actor, 'submitted');

            // Lot yang dipilih disimpan di baris (batch/ED/serial) agar tetap tercatat saat disahkan.
            foreach ($document->lines()->get() as $index => $line) {
                $lot = $this->sourceLot($lines[$index]['lot_id'] ?? null, $line, (int) $data['warehouse_id'], $index);

                if ($lot) {
                    $line->forceFill(['batch_no' => $lot->batch_no, 'expiry_date' => $lot->expiry_date, 'serial_no' => $lot->serial_no])->save();
                }
            }

            return $document;
        }, 3);
    }

    public function decideWriteoff(LogisticDocument $document, User $actor, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($document, $actor, $approve, $note): void {
            $document = $this->locked($document, 'writeoff', ['submitted']);
            $this->assertNotSelf($document, $actor, 'mengesahkan berita acara yang Anda ajukan sendiri');

            if (! $approve) {
                if (blank($note)) {
                    throw ValidationException::withMessages(['reason' => 'Alasan penolakan wajib diisi.']);
                }

                $this->book->transition($document, 'rejected', 'rejected', $actor, $note, ['approved_by' => $actor->id, 'approval_note' => $note]);

                return;
            }

            $entries = $document->lines()->get()->map(function (LogisticDocumentLine $line) use ($document): array {
                $hasLot = $line->batch_no !== '' || $line->expiry_date !== null || $line->serial_no !== '';
                $lot = $hasLot ? LogisticStockLot::query()->where('logistic_item_id', $line->logistic_item_id)->where('warehouse_id', $document->warehouse_id)
                    ->where('lot_key', LogisticStockLot::key($line->batch_no, $line->expiry_date, $line->serial_no))->first() : null;

                return ['item_id' => $line->logistic_item_id, 'warehouse_id' => $document->warehouse_id, 'quantity' => -(float) $line->quantity, 'type' => 'writeoff', 'line_id' => $line->id,
                    'lot_id' => $lot?->id, 'note' => config("logistics.writeoff_reasons.{$document->reason_type}")];
            })->all();

            $this->ledger->post($document, $entries, $actor);
            $this->book->transition($document, 'posted', 'approved', $actor, $note, [
                'approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note, 'posted_at' => now(), 'posted_by' => $actor->id,
            ]);
        });
    }

    /**
     * Reversal: kartu stok dibalik, dokumen tetap tersimpan dengan status reversal.
     */
    public function reverse(LogisticDocument $document, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document = $this->locked($document, $document->type, match ($document->type) {
                'issue_request' => ['issued', 'received'],
                'goods_receipt', 'transfer', 'vendor_return', 'unit_return', 'writeoff', 'opname' => ['posted'],
                default => [],
            });

            $this->ledger->reverse($document, $actor, $reason);
            $this->book->transition($document, 'reversed', 'reversed', $actor, $reason, ['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);

            if ($document->type === 'goods_receipt' && $document->parent_id) {
                $order = LogisticDocument::query()->lockForUpdate()->findOrFail($document->parent_id);

                if ($order->status === 'completed') {
                    $order->forceFill(['status' => 'partial'])->save();
                }

                $this->procurement->refreshOrderStatus($order, $actor);
            }
        });
    }

    protected function markPosted(LogisticDocument $document, User $actor): void
    {
        $document->forceFill(['posted_at' => now(), 'posted_by' => $actor->id])->save();
        $this->book->event($document, 'posted', null, $actor);
    }

    /**
     * Lot asal yang dipilih pengguna untuk baris keluar (null = FEFO).
     */
    protected function sourceLot(mixed $lotId, LogisticDocumentLine $line, int $warehouseId, int $index): ?LogisticStockLot
    {
        if (! $lotId) {
            return null;
        }

        $lot = LogisticStockLot::query()->find($lotId);

        if (! $lot || $lot->logistic_item_id !== $line->logistic_item_id || $lot->warehouse_id !== $warehouseId) {
            throw ValidationException::withMessages(["lines.{$index}.lot_id" => 'Batch tidak ditemukan di gudang asal.']);
        }

        return $lot;
    }

    /**
     * Baris keluar memakai lot dari stok, bukan input batch bebas.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    protected function withoutLot(array $lines): array
    {
        return array_map(fn (array $line) => array_diff_key($line, ['lot_id' => true]), $lines);
    }
}
