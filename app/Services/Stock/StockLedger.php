<?php

namespace App\Services\Stock;

use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodRequestAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur untuk mengubah status/lokasi produk darah.
 *
 * Setiap perubahan:
 * - dikunci per baris dan memakai update bersyarat (status lama harus sama),
 *   sehingga dua transaksi bersamaan tidak dapat mengeluarkan kantong yang sama;
 * - menghasilkan satu baris ledger append-only dengan kuantitas +1/-1/0
 *   terhadap stok fisik di UDD.
 */
class StockLedger
{
    /**
     * @param  list<string>  $allowedFrom  status asal yang diizinkan
     * @param  array<string, mixed>  $context  to_location_id, hospital_id, reference, reason, evidence_path, approved_by, component (kolom tambahan BloodComponent)
     */
    public function move(BloodComponent $component, string $type, string $toStatus, array $allowedFrom, ?User $actor, array $context = []): BloodMovement
    {
        return DB::transaction(function () use ($component, $type, $toStatus, $allowedFrom, $actor, $context): BloodMovement {
            /** @var BloodComponent $current */
            $current = BloodComponent::query()->lockForUpdate()->findOrFail($component->id);

            if (! in_array($current->status, $allowedFrom, true)) {
                throw ValidationException::withMessages([
                    'component' => "Kantong {$current->component_number} berstatus \"".config("stock.component_statuses.{$current->status}", $current->status).'" sehingga transaksi ini tidak dapat dilakukan.',
                ]);
            }

            $toLocation = array_key_exists('to_location_id', $context) ? $context['to_location_id'] : $current->storage_location_id;
            $updates = [
                'status' => $toStatus,
                'storage_location_id' => $toLocation,
                'updated_at' => now(),
                ...($context['component'] ?? []),
            ];

            // Update bersyarat: gagal bila status sudah diubah transaksi lain.
            $affected = BloodComponent::query()->whereKey($current->id)->where('status', $current->status)->update($updates);

            if ($affected !== 1) {
                throw ValidationException::withMessages(['component' => "Kantong {$current->component_number} baru saja diproses transaksi lain. Muat ulang data."]);
            }

            $movement = BloodMovement::query()->create([
                'blood_component_id' => $current->id,
                'type' => $type,
                'quantity' => $this->quantity($current->status, $toStatus),
                'from_status' => $current->status,
                'to_status' => $toStatus,
                'from_location_id' => $current->storage_location_id,
                'to_location_id' => $toLocation,
                'component_type_id' => $current->component_type_id,
                'abo' => $updates['abo'] ?? $current->abo,
                'rh' => $updates['rh'] ?? $current->rh,
                'hospital_id' => $context['hospital_id'] ?? null,
                'reference' => $context['reference'] ?? null,
                'reason' => $context['reason'] ?? null,
                'evidence_path' => $context['evidence_path'] ?? null,
                'performed_by' => $actor?->id,
                'approved_by' => $context['approved_by'] ?? null,
                'occurred_at' => $context['occurred_at'] ?? now(),
            ]);

            // Kantong teralokasi yang keluar dari status "reserved" selain karena
            // dikirim (mis. dinyatakan tidak layak, kedaluwarsa, dimusnahkan)
            // membatalkan alokasinya agar permintaan dapat dialokasikan ulang.
            if ($current->status === 'reserved' && ! in_array($toStatus, ['reserved', 'distributed'], true)) {
                BloodRequestAllocation::query()->where('blood_component_id', $current->id)->where('status', 'reserved')->update([
                    'status' => 'cancelled',
                    'cancelled_reason' => $context['reason'] ?? config("stock.movement_types.{$type}"),
                    'updated_at' => now(),
                ]);
            }

            $component->setRawAttributes(BloodComponent::query()->findOrFail($current->id)->getAttributes(), true);

            return $movement;
        });
    }

    /**
     * Mencatat penerimaan produk baru ke stok (status awal).
     */
    public function receive(BloodComponent $component, string $status, ?User $actor, ?string $reason = null): BloodMovement
    {
        return BloodMovement::query()->create([
            'blood_component_id' => $component->id,
            'type' => 'receive',
            'quantity' => 1,
            'from_status' => null,
            'to_status' => $status,
            'to_location_id' => $component->storage_location_id,
            'component_type_id' => $component->component_type_id,
            'abo' => $component->abo,
            'rh' => $component->rh,
            'reason' => $reason,
            'performed_by' => $actor?->id,
            'occurred_at' => $component->produced_at,
        ]);
    }

    public function quantity(?string $from, string $to): int
    {
        $inStock = config('stock.in_stock_statuses');

        return (int) in_array($to, $inStock, true) - (int) ($from !== null && in_array($from, $inStock, true));
    }
}
