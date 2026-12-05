<?php

namespace App\Actions\Stock;

use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\StockLedger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat pengolahan kantong primer menjadi produk (termasuk darah lengkap
 * bila disimpan utuh). Produk baru selalu masuk karantina; bila hasil lab
 * kantong sudah dinyatakan tidak lulus, produk langsung berstatus tidak layak.
 */
class ProcessBloodUnit
{
    public function __construct(
        protected StockLedger $ledger,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<array{component_type_id: int, code: string, volume_ml?: int|null, expires_at: string, storage_location_id: int}>  $products
     * @return Collection<int, BloodComponent>
     */
    public function handle(BloodUnit $unit, array $products, Carbon $producedAt, User $actor): Collection
    {
        if ($unit->processing_status !== 'pending') {
            throw ValidationException::withMessages(['products' => 'Kantong ini sudah diolah atau donasinya dibatalkan.']);
        }

        return DB::transaction(function () use ($unit, $products, $producedAt, $actor): Collection {
            $unit = BloodUnit::query()->lockForUpdate()->findOrFail($unit->id);

            if ($unit->processing_status !== 'pending') {
                throw ValidationException::withMessages(['products' => 'Kantong ini baru saja diolah petugas lain.']);
            }

            $created = new Collection;
            $usedCodes = [];

            foreach ($products as $product) {
                $code = strtoupper($product['code']);
                $usedCodes[$code] = ($usedCodes[$code] ?? 0) + 1;
                $suffix = $usedCodes[$code] > 1 ? "-{$code}{$usedCodes[$code]}" : "-{$code}";
                $status = $unit->lab_status === 'fail' ? 'unfit' : 'quarantine';

                $component = new BloodComponent([
                    'component_number' => $unit->bag_number.$suffix,
                    'blood_unit_id' => $unit->id,
                    'component_type_id' => $product['component_type_id'],
                    'abo' => $unit->abo,
                    'rh' => $unit->rh,
                    'volume_ml' => $product['volume_ml'] ?? null,
                    'produced_at' => $producedAt,
                    'expires_at' => Carbon::parse($product['expires_at']),
                    'storage_location_id' => $product['storage_location_id'],
                    'produced_by' => $actor->id,
                ]);
                // Status awal ditetapkan di sini; perubahan selanjutnya hanya melalui StockLedger.
                $component->forceFill(['status' => $status, 'status_reason' => $status === 'unfit' ? 'Hasil laboratorium tidak memenuhi syarat.' : null])->save();

                $this->ledger->receive($component, $status, $actor);
                $created->push($component);
            }

            $unit->forceFill(['processing_status' => 'processed', 'processed_at' => $producedAt])->save();

            $this->auditLogger->log('blood_units.processed', $unit, newValues: [
                'bag_number' => $unit->bag_number,
                'components' => $created->pluck('component_number')->all(),
            ]);

            return $created;
        });
    }
}
