<?php

namespace App\Actions\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticDocumentLine;
use App\Models\LogisticItem;
use App\Models\LogisticStockLot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\InventoryLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock opname & rekonsiliasi (PRD 10.4).
 *
 * Saat opname dimulai saldo sistem per lot dicatat dan gudang dibekukan
 * (transaksi lain ditolak InventoryLedger) sampai opname disahkan/dibatalkan,
 * sehingga selisih = hasil hitung − saldo sistem tetap akurat.
 */
class StockOpnameWorkflow
{
    use GuardsDocuments;

    public function __construct(protected DocumentBook $book, protected InventoryLedger $ledger) {}

    public function start(int $warehouseId, User $actor, ?string $notes, ?int $categoryId = null): LogisticDocument
    {
        return DB::transaction(function () use ($warehouseId, $actor, $notes, $categoryId): LogisticDocument {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($warehouseId);

            if ($active = $warehouse->activeOpname()) {
                throw ValidationException::withMessages(['warehouse_id' => "Gudang {$warehouse->name} masih dalam opname {$active->number}."]);
            }

            $lots = LogisticStockLot::query()->where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)
                ->when($categoryId, fn ($q) => $q->whereHas('item', fn ($item) => $item->where('category_id', $categoryId)))
                ->orderBy('logistic_item_id')->orderBy('expiry_date')->orderBy('id')->get();

            $lines = $lots->map(fn (LogisticStockLot $lot) => [
                'item_id' => $lot->logistic_item_id, 'quantity' => $lot->quantity, 'system_quantity' => $lot->quantity,
                'batch_no' => $lot->batch_no, 'expiry_date' => $lot->expiry_date, 'serial_no' => $lot->serial_no,
            ])->all();

            return $this->book->create('opname', ['warehouse_id' => $warehouse->id, 'notes' => $notes, 'purpose' => $categoryId ? 'category:'.$categoryId : null], $lines, $actor, 'counting');
        }, 3);
    }

    /**
     * @param  array<int, array{counted: float|int|string|null, note?: string|null}>  $counts  per id baris
     * @param  list<array<string, mixed>>  $found  barang/lot yang ditemukan tetapi tidak ada di sistem
     */
    public function saveCount(LogisticDocument $document, array $counts, array $found, User $actor): void
    {
        DB::transaction(function () use ($document, $counts, $found, $actor): void {
            $document = $this->locked($document, 'opname', ['counting']);

            foreach ($document->lines()->get() as $line) {
                if (! array_key_exists($line->id, $counts)) {
                    continue;
                }

                $counted = $counts[$line->id]['counted'];
                $line->forceFill([
                    'accepted_quantity' => $counted === null || $counted === '' ? null : round((float) $counted, 3),
                    'note' => $counts[$line->id]['note'] ?? $line->note,
                ])->save();
            }

            foreach ($found as $index => $item) {
                $lotKey = LogisticStockLot::key($item['batch_no'] ?? '', $item['expiry_date'] ?? null, $item['serial_no'] ?? '');
                $exists = $document->lines()->get()->contains(fn (LogisticDocumentLine $line) => $line->logistic_item_id === (int) $item['item_id']
                    && LogisticStockLot::key($line->batch_no, $line->expiry_date, $line->serial_no) === $lotKey);

                if ($exists) {
                    throw ValidationException::withMessages(["found.{$index}.item_id" => 'Barang dengan batch ini sudah ada di daftar hitung.']);
                }

                LogisticDocumentLine::query()->create([
                    'logistic_document_id' => $document->id, 'logistic_item_id' => $item['item_id'], 'quantity' => 0,
                    'system_quantity' => (string) $this->ledgerLotQuantity((int) $item['item_id'], (int) $document->warehouse_id, $lotKey),
                    'accepted_quantity' => round((float) $item['counted'], 3), 'batch_no' => trim((string) ($item['batch_no'] ?? '')),
                    'expiry_date' => $item['expiry_date'] ?? null, 'serial_no' => trim((string) ($item['serial_no'] ?? '')), 'note' => $item['note'] ?? 'Ditemukan saat opname',
                ]);
            }

            $this->book->event($document, 'counted', null, $actor);
        });
    }

    public function submit(LogisticDocument $document, User $actor): void
    {
        DB::transaction(function () use ($document, $actor): void {
            $document = $this->locked($document, 'opname', ['counting']);
            $lines = $document->lines()->with('item')->get();

            foreach ($lines as $line) {
                if ($line->accepted_quantity === null) {
                    throw ValidationException::withMessages(['counts' => "Hasil hitung {$line->item->name} belum diisi."]);
                }

                if ($this->difference($line) !== 0.0 && blank($line->note)) {
                    throw ValidationException::withMessages(['counts' => "Keterangan selisih {$line->item->name} wajib diisi."]);
                }
            }

            $this->book->transition($document, 'submitted', 'submitted', $actor);
        });
    }

    /**
     * Pengesahan: selisih diposting sebagai penyesuaian kartu stok.
     */
    public function approve(LogisticDocument $document, User $actor, ?string $note): void
    {
        DB::transaction(function () use ($document, $actor, $note): void {
            $document = $this->locked($document, 'opname', ['submitted']);
            $this->assertNotSelf($document, $actor, 'mengesahkan stock opname yang Anda lakukan sendiri');
            $entries = [];

            foreach ($document->lines()->get() as $line) {
                $difference = $this->difference($line);

                if ($difference === 0.0) {
                    continue;
                }

                $lot = LogisticStockLot::query()->where('logistic_item_id', $line->logistic_item_id)->where('warehouse_id', $document->warehouse_id)
                    ->where('lot_key', LogisticStockLot::key($line->batch_no, $line->expiry_date, $line->serial_no))->first();

                $entries[] = [
                    'item_id' => $line->logistic_item_id, 'warehouse_id' => $document->warehouse_id, 'quantity' => $difference, 'type' => 'opname', 'line_id' => $line->id,
                    'lot_id' => $lot?->id, 'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date, 'serial_no' => $line->serial_no, 'note' => $line->note,
                ];
            }

            if ($entries !== []) {
                $this->ledger->post($document, $entries, $actor);
            }

            $this->book->transition($document, 'posted', 'approved', $actor, $note, [
                'approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note, 'posted_at' => now(), 'posted_by' => $actor->id,
            ]);
        });
    }

    public function returnForRecount(LogisticDocument $document, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document = $this->locked($document, 'opname', ['submitted']);
            $this->book->transition($document, 'counting', 'returned', $actor, $reason);
        });
    }

    public function cancel(LogisticDocument $document, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document = $this->locked($document, 'opname', ['counting', 'submitted']);
            $this->book->transition($document, 'cancelled', 'cancelled', $actor, $reason, ['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
        });
    }

    public function difference(LogisticDocumentLine $line): float
    {
        if ($line->accepted_quantity === null) {
            return 0.0;
        }

        $difference = round((float) $line->accepted_quantity - (float) $line->system_quantity, 3);

        return abs($difference) < 0.0005 ? 0.0 : $difference;
    }

    protected function ledgerLotQuantity(int $itemId, int $warehouseId, string $lotKey): float
    {
        LogisticItem::query()->findOrFail($itemId);

        return (float) (LogisticStockLot::query()->where('logistic_item_id', $itemId)->where('warehouse_id', $warehouseId)->where('lot_key', $lotKey)->value('quantity') ?? 0);
    }
}
