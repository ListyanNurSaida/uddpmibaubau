<?php

namespace App\Services\Stock;

use App\Enums\StockLevel;
use App\Models\BloodComponent;
use App\Models\ReferenceItem;
use App\Models\StockThreshold;
use Illuminate\Support\Collection;

/**
 * Ringkasan stok untuk dashboard internal, peringatan, dan landing page.
 */
class StockOverview
{
    /**
     * Rekap kantong di UDD per jenis komponen, golongan, dan status efektif
     * (kantong rilis yang sudah lewat tanggal kedaluwarsa dihitung "expired").
     *
     * @return Collection<int, array{component_type_id: int, abo: string|null, rh: string|null, status: string, total: int}>
     */
    public function counts(): Collection
    {
        return BloodComponent::query()->inStock()->get(['component_type_id', 'abo', 'rh', 'status', 'expires_at'])
            ->map(fn (BloodComponent $component) => [
                'component_type_id' => $component->component_type_id,
                'abo' => $component->abo,
                'rh' => $component->rh,
                'status' => in_array($component->status, ['released', 'quarantine'], true) && $component->isExpired() ? 'expired' : $component->status,
            ])
            ->groupBy(fn (array $row) => implode('|', [$row['component_type_id'], $row['abo'], $row['rh'], $row['status']]))
            ->map(fn (Collection $rows) => [...$rows->first(), 'total' => $rows->count()])
            ->values();
    }

    /**
     * Jumlah tersedia per golongan ABO (semua komponen), dipakai untuk ambang total.
     *
     * @return array<string, int>
     */
    public function availableByAbo(?int $componentTypeId = null): array
    {
        return BloodComponent::query()->available()
            ->when($componentTypeId, fn ($query) => $query->where('component_type_id', $componentTypeId))
            ->whereNotNull('abo')
            ->selectRaw('abo, count(*) as total')->groupBy('abo')->pluck('total', 'abo')
            ->map(fn ($total) => (int) $total)->all();
    }

    public function level(int $available, ?StockThreshold $threshold): ?StockLevel
    {
        if ($threshold === null) {
            return null;
        }

        return match (true) {
            $available < $threshold->critical_below => StockLevel::Critical,
            $available < $threshold->low_below => StockLevel::Low,
            default => StockLevel::Safe,
        };
    }

    /**
     * Peringatan stok di bawah ambang yang dikonfigurasi.
     *
     * @return list<array{component: string, abo: string, available: int, level: string, critical_below: int, low_below: int}>
     */
    public function thresholdAlerts(): array
    {
        $types = ReferenceItem::query()->ofType('blood-components')->pluck('name', 'id');
        $alerts = [];

        foreach (StockThreshold::query()->get() as $threshold) {
            $available = $this->availableByAbo($threshold->component_type_id)[$threshold->abo] ?? 0;
            $level = $this->level($available, $threshold);

            if ($level !== null && $level !== StockLevel::Safe) {
                $alerts[] = [
                    'component' => $threshold->component_type_id ? ($types[$threshold->component_type_id] ?? '?') : 'Semua komponen',
                    'abo' => $threshold->abo,
                    'available' => $available,
                    'level' => $level->value,
                    'critical_below' => $threshold->critical_below,
                    'low_below' => $threshold->low_below,
                ];
            }
        }

        return $alerts;
    }

    public function nearExpiryDays(): int
    {
        return max(0, (int) config('udd.stock.near_expiry_days', 3));
    }
}
