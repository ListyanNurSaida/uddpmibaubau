<?php

namespace App\Services\Stock;

use App\Models\BloodComponent;
use App\Models\LabParameter;

/**
 * Persyaratan minimal sebelum produk darah boleh dirilis (PRD 3.4).
 * Persyaratan klinis spesifik (parameter uji) berasal dari konfigurasi SOP.
 */
class ReleaseRequirements
{
    /**
     * @return list<array{key: string, label: string, met: bool}>
     */
    public function checklist(BloodComponent $component): array
    {
        $unit = $component->unit()->with('donation')->first();
        $requiredParameters = LabParameter::query()->where('is_active', true)->where('required_for_release', true)->count();

        return [
            ['key' => 'quarantine', 'label' => 'Kantong berstatus karantina', 'met' => $component->status === 'quarantine'],
            ['key' => 'parameters', 'label' => 'Parameter uji wajib telah dikonfigurasi sesuai SOP', 'met' => $requiredParameters > 0],
            ['key' => 'lab', 'label' => 'Hasil laboratorium tervalidasi dan memenuhi syarat', 'met' => $unit?->lab_status === 'pass'],
            ['key' => 'blood_group', 'label' => 'Golongan darah ABO & Rh terkonfirmasi laboratorium', 'met' => $component->abo !== null && $component->rh !== null],
            ['key' => 'expiry', 'label' => 'Belum kedaluwarsa', 'met' => ! $component->isExpired()],
            ['key' => 'donation', 'label' => 'Data donasi asal valid (tidak dibatalkan)', 'met' => $unit?->donation?->status === 'completed'],
        ];
    }

    /**
     * @return list<string>
     */
    public function unmet(BloodComponent $component): array
    {
        return collect($this->checklist($component))->reject(fn (array $item) => $item['met'])->pluck('label')->values()->all();
    }
}
