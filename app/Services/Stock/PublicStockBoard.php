<?php

namespace App\Services\Stock;

use App\Enums\StockLevel;
use App\Models\BloodComponent;
use App\Models\ReferenceItem;
use App\Models\StockThreshold;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pengelolaan data stok darah publik yang dapat diinput cepat melalui menu Dashboard,
 * maupun dihitung otomatis dari kantong berstatus rilis dan belum kedaluwarsa.
 */
class PublicStockBoard
{
    public const KEY_ENABLED = 'udd.public_stock.manual_enabled';

    public const KEY_ENTRIES = 'udd.public_stock.entries';

    public const KEY_UPDATED_AT = 'udd.public_stock.updated_at';

    public function __construct(
        protected SettingsRepository $settings,
        protected StockOverview $overview,
        protected AuditLogger $auditLogger,
    ) {}

    public function isManualEnabled(): bool
    {
        return filter_var($this->settings->get(self::KEY_ENABLED, false), FILTER_VALIDATE_BOOL);
    }

    public function updatedAt(): ?Carbon
    {
        $raw = $this->settings->get(self::KEY_UPDATED_AT);

        return is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;
    }

    /**
     * @return array<int, array{A: int, B: int, O: int, AB: int}>
     */
    public function manualEntries(): array
    {
        $raw = $this->settings->get(self::KEY_ENTRIES);
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);

        if (! is_array($decoded)) {
            return [];
        }

        $normalized = [];
        foreach ($decoded as $typeId => $counts) {
            if (! is_array($counts)) {
                continue;
            }
            $normalized[(int) $typeId] = [
                'A' => max(0, (int) ($counts['A'] ?? 0)),
                'B' => max(0, (int) ($counts['B'] ?? 0)),
                'O' => max(0, (int) ($counts['O'] ?? 0)),
                'AB' => max(0, (int) ($counts['AB'] ?? 0)),
            ];
        }

        return $normalized;
    }

    /**
     * Daftar komponen darah aktif beserta jumlah stok publik saat ini (manual / otomatis)
     * untuk ditampilkan dan diedit di menu Dashboard.
     *
     * @return list<array{id: int, code: string, name: string, show_public: bool, A: int, B: int, O: int, AB: int, auto_A: int, auto_B: int, auto_O: int, auto_AB: int}>
     */
    public function dashboardRows(): array
    {
        $types = ReferenceItem::query()
            ->ofType('blood-components')
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $manual = $this->manualEntries();
        $useManual = $this->isManualEnabled();
        $auto = $this->automaticMatrix($types->pluck('id')->all());

        return $types->map(function (ReferenceItem $type) use ($manual, $useManual, $auto): array {
            $autoRow = $auto[$type->id] ?? ['A' => 0, 'B' => 0, 'O' => 0, 'AB' => 0];
            $manualRow = $manual[$type->id] ?? null;
            $source = $useManual && $manualRow !== null ? $manualRow : ($useManual ? ['A' => 0, 'B' => 0, 'O' => 0, 'AB' => 0] : $autoRow);

            return [
                'id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'show_public' => ($type->attributes['show_public'] ?? null) === 'yes',
                'A' => $source['A'],
                'B' => $source['B'],
                'O' => $source['O'],
                'AB' => $source['AB'],
                'auto_A' => $autoRow['A'],
                'auto_B' => $autoRow['B'],
                'auto_O' => $autoRow['O'],
                'auto_AB' => $autoRow['AB'],
            ];
        })->values()->all();
    }

    /**
     * Simpan jumlah stok publik per komponen + pilihan tampil dari Dashboard.
     *
     * @param  list<array{id: int, show_public: bool, A: int, B: int, O: int, AB: int}>  $rows
     */
    public function saveManual(array $rows, User $actor): void
    {
        $items = ReferenceItem::query()
            ->ofType('blood-components')
            ->whereIn('id', array_column($rows, 'id'))
            ->get()
            ->keyBy('id');

        $entries = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $item = $items->get($id);
            if ($item === null) {
                continue;
            }

            $show = (bool) $row['show_public'];
            $attrs = is_array($item->attributes) ? $item->attributes : [];
            $nextShow = $show ? 'yes' : 'no';

            if (($attrs['show_public'] ?? null) !== $nextShow) {
                $attrs['show_public'] = $nextShow;
                $item->forceFill(['attributes' => $attrs])->save();
            }

            $entries[$id] = [
                'A' => max(0, (int) $row['A']),
                'B' => max(0, (int) $row['B']),
                'O' => max(0, (int) $row['O']),
                'AB' => max(0, (int) $row['AB']),
            ];
        }

        $now = now()->toIso8601String();
        $this->settings->setMany([
            self::KEY_ENABLED => '1',
            self::KEY_ENTRIES => json_encode($entries, JSON_UNESCAPED_UNICODE),
            self::KEY_UPDATED_AT => $now,
        ], $actor, 'public_stock.updated');

        $this->auditLogger->log('public_stock.dashboard_saved', metadata: ['rows' => count($entries)]);
    }

    public function resetToAutomatic(User $actor): void
    {
        $this->settings->setMany([
            self::KEY_ENABLED => '0',
            self::KEY_UPDATED_AT => now()->toIso8601String(),
        ], $actor, 'public_stock.reset_automatic');
    }

    /**
     * Agregat otomatis per komponen & golongan ABO dari kantong darah rilis tersedia.
     *
     * @param  list<int>  $typeIds
     * @return array<int, array{A: int, B: int, O: int, AB: int}>
     */
    public function automaticMatrix(array $typeIds): array
    {
        if ($typeIds === []) {
            return [];
        }

        $rows = BloodComponent::query()
            ->available()
            ->whereNotNull('abo')
            ->whereIn('component_type_id', $typeIds)
            ->selectRaw('component_type_id, abo, count(*) as total')
            ->groupBy('component_type_id', 'abo')
            ->get();

        $matrix = [];
        foreach ($rows as $row) {
            $typeId = (int) $row->component_type_id;
            $abo = strtoupper((string) $row->abo);
            if (! in_array($abo, ['A', 'B', 'O', 'AB'], true)) {
                continue;
            }
            $matrix[$typeId] ??= ['A' => 0, 'B' => 0, 'O' => 0, 'AB' => 0];
            $matrix[$typeId][$abo] = (int) $row->total;
        }

        return $matrix;
    }

    /**
     * Level kecukupan stok publik untuk golongan ABO atau sel komponen berdasarkan StockThreshold.
     */
    public function levelFor(int $total, ?StockThreshold $threshold): StockLevel
    {
        if ($threshold !== null) {
            return $this->overview->level($total, $threshold) ?? StockLevel::Available;
        }

        return match (true) {
            $total <= 0 => StockLevel::Critical,
            $total < 10 => StockLevel::Low,
            default => StockLevel::Safe,
        };
    }

    /**
     * @return Collection<string, StockThreshold>
     */
    public function aboThresholds(): Collection
    {
        return StockThreshold::query()->whereNull('component_type_id')->get()->keyBy('abo');
    }
}
