<?php

namespace App\Services\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur yang mengubah saldo logistik.
 *
 * - Baris gudang yang terlibat dikunci lebih dulu (urut id), sehingga dua
 *   transaksi pada gudang yang sama berjalan berurutan dan stock opname yang
 *   sedang berjalan dapat membekukan gudang.
 * - Saldo per lot dikunci FOR UPDATE, diperiksa agar tidak negatif, lalu
 *   setiap perubahan dicatat sebagai baris kartu stok append-only.
 * - Pengeluaran tanpa lot tertentu dialokasikan FEFO (kedaluwarsa terdekat dulu).
 */
class InventoryLedger
{
    protected const EPSILON = 0.0005;

    /**
     * @param  list<array{item_id: int, warehouse_id: int, quantity: float|int|string, type: string, line_id?: int|null, lot_id?: int|null, batch_no?: string|null, expiry_date?: mixed, serial_no?: string|null, unit_cost?: float|string|null, note?: string|null}>  $entries
     * @return Collection<int, LogisticMovement>
     */
    public function post(LogisticDocument $document, array $entries, ?User $actor): Collection
    {
        return DB::transaction(function () use ($document, $entries, $actor): Collection {
            $this->lockWarehouses(collect($entries)->pluck('warehouse_id')->all(), $document);
            $items = LogisticItem::query()->whereIn('id', collect($entries)->pluck('item_id')->unique())->get()->keyBy('id');
            $movements = collect();
            $now = now();

            foreach ($entries as $index => $entry) {
                $quantity = round((float) $entry['quantity'], 3);

                if (abs($quantity) < self::EPSILON) {
                    continue;
                }

                /** @var LogisticItem $item */
                $item = $items[$entry['item_id']];

                $allocations = $quantity > 0
                    ? [[$this->inboundLot($item, (int) $entry['warehouse_id'], $entry, $index), $quantity]]
                    : $this->outboundLots($item, (int) $entry['warehouse_id'], -$quantity, $entry['lot_id'] ?? null, $entry, $index);

                foreach ($allocations as [$lot, $delta]) {
                    $movements->push($this->apply($document, $lot, $delta, $entry, $actor, $now));
                }
            }

            return $movements;
        });
    }

    /**
     * Membalik seluruh kartu stok dokumen (tidak menghapus baris lama).
     *
     * @return Collection<int, LogisticMovement>
     */
    public function reverse(LogisticDocument $document, ?User $actor, string $reason): Collection
    {
        return DB::transaction(function () use ($document, $actor, $reason): Collection {
            $originals = LogisticMovement::query()->where('logistic_document_id', $document->id)->whereNull('reversal_of_id')
                ->whereNotIn('id', LogisticMovement::query()->whereNotNull('reversal_of_id')->select('reversal_of_id'))
                ->orderBy('id')->get();

            $this->lockWarehouses($originals->pluck('warehouse_id')->all(), $document->type === 'opname' ? $document : null, true);
            $now = now();

            return $originals->map(function (LogisticMovement $movement) use ($document, $actor, $reason, $now): LogisticMovement {
                /** @var LogisticStockLot $lot */
                $lot = LogisticStockLot::query()->lockForUpdate()->findOrFail($movement->logistic_stock_lot_id);

                return $this->apply($document, $lot, -round((float) $movement->quantity, 3), [
                    'type' => 'reversal', 'line_id' => $movement->logistic_document_line_id, 'unit_cost' => $movement->unit_cost,
                    'note' => $reason, 'reversal_of_id' => $movement->id,
                ], $actor, $now);
            });
        });
    }

    /**
     * Saldo tersedia per barang di gudang (tanpa penguncian; untuk tampilan).
     */
    public function available(int $itemId, int $warehouseId): float
    {
        return round((float) LogisticStockLot::query()->where('logistic_item_id', $itemId)->where('warehouse_id', $warehouseId)->sum('quantity'), 3);
    }

    /**
     * @param  list<int|string|null>  $warehouseIds
     */
    protected function lockWarehouses(array $warehouseIds, ?LogisticDocument $document, bool $reversal = false): void
    {
        $ids = collect($warehouseIds)->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $warehouses = Warehouse::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        if ($warehouses->count() !== $ids->count()) {
            throw ValidationException::withMessages(['warehouse_id' => 'Gudang tidak ditemukan.']);
        }

        foreach ($warehouses as $warehouse) {
            if (! $warehouse->is_active && ! $reversal) {
                throw ValidationException::withMessages(['warehouse_id' => "Gudang {$warehouse->name} nonaktif."]);
            }

            $opname = $warehouse->activeOpname();

            if ($opname && $opname->id !== $document?->id) {
                throw ValidationException::withMessages([
                    'warehouse_id' => "Gudang {$warehouse->name} sedang stock opname ({$opname->number}). Transaksi ditunda sampai opname selesai.",
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    protected function inboundLot(LogisticItem $item, int $warehouseId, array $entry, int $index): LogisticStockLot
    {
        if (! empty($entry['lot_id'])) {
            return $this->lockLot((int) $entry['lot_id'], $item, $warehouseId, $index);
        }

        $batch = trim((string) ($entry['batch_no'] ?? ''));
        $serial = trim((string) ($entry['serial_no'] ?? ''));
        $expiry = ! empty($entry['expiry_date']) ? Carbon::parse($entry['expiry_date'])->toDateString() : null;
        $this->assertTracking($item, $batch, $expiry, $serial, $index);
        $key = LogisticStockLot::key($batch, $expiry, $serial);

        DB::table('logistic_stock_lots')->insertOrIgnore([
            'logistic_item_id' => $item->id, 'warehouse_id' => $warehouseId, 'lot_key' => $key, 'batch_no' => $batch,
            'expiry_date' => $expiry, 'serial_no' => $serial, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return LogisticStockLot::query()->where('logistic_item_id', $item->id)->where('warehouse_id', $warehouseId)
            ->where('lot_key', $key)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<array{0: LogisticStockLot, 1: float}>
     */
    protected function outboundLots(LogisticItem $item, int $warehouseId, float $needed, mixed $lotId, array $entry, int $index): array
    {
        if ($lotId) {
            return [[$this->lockLot((int) $lotId, $item, $warehouseId, $index), -$needed]];
        }

        $lots = LogisticStockLot::query()->where('logistic_item_id', $item->id)->where('warehouse_id', $warehouseId)
            ->where('quantity', '>', 0)->orderBy('id')->lockForUpdate()->get()
            ->sortBy(fn (LogisticStockLot $lot) => [$lot->expiry_date === null ? 1 : 0, $lot->expiry_date?->toDateString() ?? '', $lot->id])
            ->values();

        $available = round((float) $lots->sum(fn (LogisticStockLot $lot) => (float) $lot->quantity), 3);

        if ($available + self::EPSILON < $needed) {
            throw $this->insufficient($item, $available, $needed, $index);
        }

        $allocations = [];

        foreach ($lots as $lot) {
            if ($needed < self::EPSILON) {
                break;
            }

            // Lot kedaluwarsa tidak dikeluarkan otomatis (harus lewat barang kedaluwarsa).
            if ($lot->expiry_date && $lot->expiry_date->lt(today()) && ($entry['type'] ?? '') !== 'writeoff') {
                continue;
            }

            $take = min($needed, (float) $lot->quantity);
            $allocations[] = [$lot, -round($take, 3)];
            $needed = round($needed - $take, 3);
        }

        if ($needed >= self::EPSILON) {
            throw ValidationException::withMessages([
                "lines.{$index}.quantity" => "Stok {$item->name} yang belum kedaluwarsa tidak mencukupi. Catat barang kedaluwarsa melalui dokumen Barang Rusak/Hilang/Kedaluwarsa.",
            ]);
        }

        return $allocations;
    }

    protected function lockLot(int $lotId, LogisticItem $item, int $warehouseId, int $index): LogisticStockLot
    {
        $lot = LogisticStockLot::query()->whereKey($lotId)->lockForUpdate()->first();

        if (! $lot || $lot->logistic_item_id !== $item->id || $lot->warehouse_id !== $warehouseId) {
            throw ValidationException::withMessages(["lines.{$index}.lot_id" => "Batch {$item->name} tidak ditemukan di gudang ini."]);
        }

        return $lot;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    protected function apply(LogisticDocument $document, LogisticStockLot $lot, float $delta, array $entry, ?User $actor, Carbon $now): LogisticMovement
    {
        $after = round((float) $lot->quantity + $delta, 3);

        if ($after < -self::EPSILON) {
            $item = LogisticItem::query()->find($lot->logistic_item_id);

            throw ValidationException::withMessages([
                'lines' => "Stok {$item?->name} ({$lot->label()}) tidak mencukupi: tersedia ".self::number((float) $lot->quantity).', dibutuhkan '.self::number(-$delta).'.',
            ]);
        }

        if ($lot->serial_no !== '' && $after > 1 + self::EPSILON) {
            throw ValidationException::withMessages(['lines' => "Nomor seri {$lot->serial_no} sudah ada di stok."]);
        }

        $lot->forceFill(['quantity' => max(0, $after)])->save();

        return LogisticMovement::query()->create([
            'logistic_document_id' => $document->id,
            'logistic_document_line_id' => $entry['line_id'] ?? null,
            'logistic_item_id' => $lot->logistic_item_id,
            'warehouse_id' => $lot->warehouse_id,
            'logistic_stock_lot_id' => $lot->id,
            'type' => $entry['type'],
            'quantity' => $delta,
            'unit_cost' => $entry['unit_cost'] ?? null,
            'reversal_of_id' => $entry['reversal_of_id'] ?? null,
            'note' => $entry['note'] ?? null,
            'user_id' => $actor?->id,
            'occurred_at' => $now,
        ]);
    }

    protected function assertTracking(LogisticItem $item, string $batch, ?string $expiry, string $serial, int $index): void
    {
        $errors = [];

        if ($item->track_batch && $batch === '') {
            $errors["lines.{$index}.batch_no"] = "Nomor batch/lot {$item->name} wajib diisi.";
        }

        if ($item->track_expiry && $expiry === null) {
            $errors["lines.{$index}.expiry_date"] = "Tanggal kedaluwarsa {$item->name} wajib diisi.";
        }

        if ($item->track_serial && $serial === '') {
            $errors["lines.{$index}.serial_no"] = "Nomor seri {$item->name} wajib diisi.";
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected function insufficient(LogisticItem $item, float $available, float $needed, int $index): ValidationException
    {
        return ValidationException::withMessages([
            "lines.{$index}.quantity" => "Stok {$item->name} tidak mencukupi: tersedia ".self::number($available).', dibutuhkan '.self::number($needed).'.',
        ]);
    }

    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }
}
