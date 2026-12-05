<?php

namespace App\Actions\Distribution;

use App\Actions\Stock\RecordStockMovement;
use App\Models\BloodComponent;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestItem;
use App\Models\User;
use App\Services\Distribution\RequestTimeline;
use App\Services\Stock\StockPicker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mengalokasikan kantong rilis ke item permintaan dan mencatat hasil uji
 * kompatibilitas sesuai SOP. Sistem tidak memutuskan substitusi golongan:
 * golongan berbeda dari permintaan wajib disertai alasan petugas.
 */
class AllocateComponent
{
    public function __construct(
        protected RecordStockMovement $movements,
        protected StockPicker $picker,
        protected RequestTimeline $timeline,
    ) {}

    /**
     * @param  array{compatibility: string, compatibility_method?: string|null, compatibility_note?: string|null, group_override_reason?: string|null, fefo_override_reason?: string|null}  $data
     */
    public function handle(BloodRequestItem $item, BloodComponent $component, array $data, User $actor): BloodRequestAllocation
    {
        $request = $item->request;

        if (! $request->canAllocate()) {
            throw ValidationException::withMessages(['component' => 'Alokasi hanya untuk permintaan yang sudah disetujui.']);
        }

        if ($component->component_type_id !== $item->component_type_id) {
            throw ValidationException::withMessages(['component' => 'Jenis komponen kantong tidak sesuai dengan permintaan.']);
        }

        if ($data['compatibility'] === 'incompatible') {
            throw ValidationException::withMessages(['compatibility' => 'Kantong dengan hasil uji tidak kompatibel tidak dapat dialokasikan.']);
        }

        if ($data['compatibility'] === 'not_required' && ($item->componentType->attributes['crossmatch_required'] ?? 'yes') !== 'no') {
            throw ValidationException::withMessages(['compatibility' => 'Uji kompatibilitas dipersyaratkan untuk komponen ini (Master Data → Komponen Darah). Catat hasil ujinya.']);
        }

        $groupDiffers = $item->abo !== null && ($component->abo !== $item->abo || $component->rh !== $item->rh);

        if ($groupDiffers && blank($data['group_override_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'group_override_reason' => "Golongan kantong ({$component->bloodGroupLabel()}) berbeda dari permintaan ({$item->bloodGroupLabel()}). Tuliskan dasar keputusan sesuai SOP/dokter penanggung jawab.",
            ]);
        }

        $preferred = $this->picker->preferredOver($component);

        if ($preferred !== null && blank($data['fefo_override_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'fefo_override_reason' => 'Sesuai kebijakan '.strtoupper($this->picker->policy())." kantong {$preferred->component_number} seharusnya dialokasikan lebih dahulu. Tuliskan alasan bila tetap memilih kantong ini.",
            ]);
        }

        return DB::transaction(function () use ($request, $item, $component, $data, $actor, $groupDiffers, $preferred): BloodRequestAllocation {
            $item = BloodRequestItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->activeAllocationCount() >= $item->quantity) {
                throw ValidationException::withMessages(['component' => 'Jumlah kantong untuk item ini sudah terpenuhi.']);
            }

            // Penguncian kantong melalui ledger: gagal bila kantong sudah dipakai transaksi lain.
            $this->movements->reserve($component, $request->request_number, $data['compatibility_note'] ?? null, $actor);

            $allocation = BloodRequestAllocation::query()->create([
                'blood_request_id' => $request->id,
                'blood_request_item_id' => $item->id,
                'blood_component_id' => $component->id,
                'status' => 'reserved',
                'compatibility' => $data['compatibility'],
                'compatibility_method' => $data['compatibility_method'] ?? null,
                'compatibility_note' => $data['compatibility_note'] ?? null,
                'group_override_reason' => $groupDiffers ? $data['group_override_reason'] : null,
                'fefo_override_reason' => $preferred !== null ? $data['fefo_override_reason'] : null,
                'reserved_by' => $actor->id,
                'reserved_at' => now(),
            ]);

            $this->timeline->record($request, 'allocated', null, 'reserved', "{$component->component_number} — ".config("stock.compatibility_results.{$data['compatibility']}"), $actor, $allocation);

            return $allocation;
        });
    }

    public function cancel(BloodRequestAllocation $allocation, string $reason, User $actor): void
    {
        if ($allocation->status !== 'reserved') {
            throw ValidationException::withMessages(['reason' => 'Hanya alokasi yang belum dikirim yang dapat dibatalkan.']);
        }

        DB::transaction(function () use ($allocation, $reason, $actor): void {
            $this->movements->unreserve($allocation->component, $reason, $actor);
            $allocation->forceFill(['status' => 'cancelled', 'cancelled_reason' => $reason])->save();
            $this->timeline->record($allocation->request, 'allocation_cancelled', 'reserved', 'cancelled', "{$allocation->component->component_number}: {$reason}", $actor, $allocation);
        });
    }
}
