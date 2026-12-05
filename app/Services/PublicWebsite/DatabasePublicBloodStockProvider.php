<?php

namespace App\Services\PublicWebsite;

use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Data\PublicWebsite\BloodGroupStock;
use App\Data\PublicWebsite\BloodStockSummary;
use App\Enums\StockLevel;
use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\ReferenceItem;
use App\Models\StockThreshold;
use App\Services\Stock\PublicStockBoard;
use App\Services\Stock\StockOverview;
use Illuminate\Support\Carbon;

/**
 * Stok publik dari database (PRD 8.2): mendukung penginputan cepat per komponen
 * dari menu Dashboard maupun agregat otomatis kantong rilis yang belum kedaluwarsa.
 * Hanya angka agregat per golongan; tanpa nomor kantong atau identitas.
 */
class DatabasePublicBloodStockProvider implements PublicBloodStockProvider
{
    public function __construct(
        protected StockOverview $overview,
        protected PublicStockBoard $board,
    ) {}

    public function summary(): BloodStockSummary
    {
        if (! config('udd.stock.public_enabled', true)) {
            return BloodStockSummary::empty();
        }

        $types = ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (ReferenceItem $type) => ($type->attributes['show_public'] ?? null) === 'yes')
            ->keyBy('id');

        if ($types->isEmpty()) {
            return BloodStockSummary::empty();
        }

        $thresholds = StockThreshold::query()->whereNull('component_type_id')->get()->keyBy('abo');

        if ($this->board->isManualEnabled()) {
            $entries = $this->board->manualEntries();
            $groups = [];

            foreach (config('stock.abo') as $abo) {
                $components = [];
                foreach ($types as $type) {
                    $components[$type->code] = (int) ($entries[$type->id][$abo] ?? 0);
                }
                $total = array_sum($components);
                $threshold = $thresholds->get($abo);
                $level = $threshold !== null
                    ? ($this->overview->level($total, $threshold) ?? StockLevel::Available)
                    : $this->board->levelFor($total, null);

                $groups[] = new BloodGroupStock(
                    bloodGroup: $abo,
                    totalBags: $total,
                    level: $level,
                    components: $components,
                );
            }

            return new BloodStockSummary(groups: $groups, updatedAt: $this->board->updatedAt() ?? now());
        }

        $rows = BloodComponent::query()->available()->whereNotNull('abo')->whereIn('component_type_id', $types->keys())
            ->selectRaw('abo, component_type_id, count(*) as total')->groupBy('abo', 'component_type_id')->get();

        $groups = [];

        foreach (config('stock.abo') as $abo) {
            $components = $rows->where('abo', $abo)
                ->mapWithKeys(fn ($row) => [$types[$row->component_type_id]->code => (int) $row->total])
                ->all();
            $total = array_sum($components);

            $groups[] = new BloodGroupStock(
                bloodGroup: $abo,
                totalBags: $total,
                level: $this->overview->level($total, $thresholds->get($abo)) ?? StockLevel::Available,
                components: $components,
            );
        }

        $latest = BloodMovement::query()->max('created_at');

        return new BloodStockSummary(groups: $groups, updatedAt: $latest ? Carbon::parse($latest) : null);
    }
}
