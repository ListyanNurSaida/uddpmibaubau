<?php

namespace App\Services\Reporting;

use App\Models\Activity;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\LogisticItem;
use App\Models\Target;
use App\Models\User;
use App\Services\Target\TargetMetricCalculator;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan analitik terpadu untuk 12 grafik dashboard laporan (Task 15, PRD 14.1).
 * Seluruh angka bersumber dari transaksi sah, dilengkapi definisi metrik,
 * rentang tanggal, dan drill-down yang memeriksa izin pengguna.
 */
class ReportingAnalyticsService
{
    public function __construct(protected TargetMetricCalculator $targetCalculator) {}

    /**
     * @param  array{from: string, to: string, granularity?: string, hospital_id?: int|null, blood_group?: string|null, category_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, User $user): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $granularity = in_array($filters['granularity'] ?? 'day', ['day', 'week', 'month'], true)
            ? (string) $filters['granularity']
            : 'day';
        $hospitalId = ! empty($filters['hospital_id']) ? (int) $filters['hospital_id'] : null;
        $bloodGroup = ! empty($filters['blood_group']) ? (string) $filters['blood_group'] : null;
        $categoryId = ! empty($filters['category_id']) ? (int) $filters['category_id'] : null;

        $periodLabel = Format::date($from).' – '.Format::date($to);
        $granLabel = match ($granularity) {
            'week' => 'Mingguan',
            'month' => 'Bulanan',
            default => 'Harian',
        };

        // 1-4: Donor & Donasi Berhasil
        $completedDonations = DB::table('donations')
            ->join('donors', 'donors.id', '=', 'donations.donor_id')
            ->where('donations.status', 'completed')
            ->whereBetween('donations.started_at', [$from, $to])
            ->when($bloodGroup, fn ($q) => $q->where('donors.blood_group', $bloodGroup))
            ->get(['donations.id', 'donations.donor_id', 'donations.category', 'donations.started_at', 'donors.blood_group']);

        $donorTrendPoints = $this->bucketSeries($completedDonations, $granularity, 'started_at', fn (Collection $items) => $items->pluck('donor_id')->unique()->count());
        $donationPeriodPoints = $this->bucketSeries($completedDonations, $granularity, 'started_at', fn (Collection $items) => $items->count());

        $voluntaryCount = $completedDonations->where('category', 'voluntary')->count();
        $replacementCount = $completedDonations->where('category', 'replacement')->count();

        $byBloodGroup = collect(config('stock.abo', ['A', 'B', 'AB', 'O']))
            ->map(fn (string $abo) => [
                'label' => 'Gol. '.$abo,
                'value' => $completedDonations->where('blood_group', $abo)->count(),
            ])
            ->values()
            ->all();

        // 5-7: Distribusi Sah (blood_request_allocations dispatched -> blood_dispatches)
        $dispatchedRows = DB::table('blood_request_allocations as a')
            ->join('blood_dispatches as d', 'd.id', '=', 'a.dispatch_id')
            ->join('blood_components as c', 'c.id', '=', 'a.blood_component_id')
            ->join('reference_items as t', 't.id', '=', 'c.component_type_id')
            ->leftJoin('hospitals as h', 'h.id', '=', 'd.hospital_id')
            ->where('a.status', 'dispatched')
            ->whereBetween('d.dispatched_at', [$from, $to])
            ->when($hospitalId, fn ($q) => $q->where('d.hospital_id', $hospitalId))
            ->when($bloodGroup, fn ($q) => $q->where('c.abo', $bloodGroup))
            ->get(['d.dispatched_at', 'h.name as hospital', 't.code as component', 'c.abo']);

        $distByMonth = $this->bucketSeries($dispatchedRows, 'month', 'dispatched_at', fn (Collection $items) => $items->count());
        $distByHospital = $dispatchedRows->groupBy(fn ($r) => $r->hospital ?? 'Lainnya')
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'value' => $items->count()])
            ->sortByDesc('value')
            ->take(10)
            ->values()
            ->all();
        $distByCompGroup = $dispatchedRows->groupBy(fn ($r) => trim($r->component.' '.($r->abo ?? '')))
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'value' => $items->count()])
            ->sortByDesc('value')
            ->take(12)
            ->values()
            ->all();

        // 8: Status Permintaan
        $requests = BloodRequest::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($hospitalId, fn ($q) => $q->where('hospital_id', $hospitalId))
            ->get(['status']);

        $requestStatusBuckets = [
            ['label' => 'Terpenuhi', 'value' => $requests->whereIn('status', ['fulfilled', 'closed'])->count()],
            ['label' => 'Sebagian', 'value' => $requests->where('status', 'partially_fulfilled')->count()],
            ['label' => 'Ditolak / Batal', 'value' => $requests->whereIn('status', ['rejected', 'cancelled'])->count()],
            ['label' => 'Belum Diproses / Proses', 'value' => $requests->whereIn('status', ['pending_verification', 'verified', 'approved'])->count()],
        ];

        // 9: Stok Masuk / Keluar / Tersedia
        $movements = DB::table('blood_movements')
            ->whereBetween('occurred_at', [$from, $to])
            ->when($bloodGroup, fn ($q) => $q->where('abo', $bloodGroup))
            ->get(['type', 'quantity']);

        $stockIn = (int) $movements->whereIn('type', ['produced', 'returned'])->sum('quantity');
        $stockOut = (int) $movements->whereIn('type', ['dispatched', 'disposed'])->sum('quantity');
        $stockAvailable = BloodComponent::query()->available()
            ->when($bloodGroup, fn ($q) => $q->where('abo', $bloodGroup))
            ->count();

        // 10: Target vs Realisasi (target disetujui)
        $targets = Target::query()
            ->with(['period', 'scopeWorkUnit', 'scopeCategory'])
            ->where('status', 'approved')
            ->whereHas('period', fn ($q) => $q->where('ends_on', '>=', $from->toDateString())->where('starts_on', '<=', $to->toDateString()))
            ->limit(8)
            ->get()
            ->map(function (Target $t): array {
                $ev = $this->targetCalculator->evaluate($t);

                return [
                    'label' => mb_substr($ev['title'], 0, 28),
                    'target' => $ev['target_value'],
                    'actual' => $ev['actual_value'],
                    'pct' => $ev['achievement_pct'],
                ];
            })
            ->values()
            ->all();

        // 11: Kegiatan per Kategori
        $activitiesByCategory = Activity::query()
            ->with('category:id,name')
            ->whereBetween('starts_at', [$from, $to])
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->get()
            ->groupBy(fn (Activity $a) => $a->category?->name ?? 'Tanpa kategori')
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'value' => $items->count()])
            ->sortByDesc('value')
            ->values()
            ->all();

        // 12: Penggunaan Logistik & Stok Minimum
        $logisticUsage = DB::table('logistic_movements as m')
            ->join('logistic_items as i', 'i.id', '=', 'm.logistic_item_id')
            ->where('m.quantity', '<', 0)
            ->whereBetween('m.occurred_at', [$from, $to])
            ->selectRaw('i.name as label, SUM(ABS(m.quantity)) as total')
            ->groupBy('i.id', 'i.name')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => round((float) $r->total, 2)])
            ->all();

        $stockTotalsByItem = DB::table('logistic_stock_lots')
            ->selectRaw('logistic_item_id, COALESCE(SUM(quantity), 0) as total_qty')
            ->groupBy('logistic_item_id')
            ->pluck('total_qty', 'logistic_item_id');

        $lowStockItems = LogisticItem::query()
            ->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->get(['id', 'min_stock'])
            ->filter(fn ($item) => (float) ($stockTotalsByItem[$item->id] ?? 0) < (float) $item->min_stock)
            ->count();

        $drill = fn (string $permission, string $label, string $routeName, array $params = []) => $user->can($permission)
            ? ['label' => $label, 'href' => route($routeName, $params)]
            : null;

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'label' => $periodLabel, 'granularity' => $granularity],
            'summary' => [
                'unique_donors' => $completedDonations->pluck('donor_id')->unique()->count(),
                'completed_donations' => $completedDonations->count(),
                'dispatched_units' => $dispatchedRows->count(),
                'available_stock' => $stockAvailable,
                'low_logistic_items' => $lowStockItems,
            ],
            'charts' => [
                [
                    'key' => 'donor_trend',
                    'title' => "Tren Pendonor Unik ({$granLabel})",
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'COUNT(DISTINCT donor_id) pada pengambilan darah berstatus selesai (completed) dalam periode.',
                    'drilldown' => $drill('donors.view', 'Lihat data pendonor', 'donors.index'),
                    'points' => $donorTrendPoints,
                ],
                [
                    'key' => 'voluntary_vs_replacement',
                    'title' => 'Donor Sukarela vs Pengganti',
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'Perbandingan donasi selesai kategori Sukarela dan Pengganti.',
                    'drilldown' => $drill('donor-reports.view', 'Lihat laporan donor', 'donors.report', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
                    'points' => [
                        ['label' => 'Sukarela', 'value' => $voluntaryCount],
                        ['label' => 'Pengganti', 'value' => $replacementCount],
                    ],
                ],
                [
                    'key' => 'donor_by_blood_group',
                    'title' => 'Donasi per Golongan Darah',
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'Jumlah donasi selesai dikelompokkan menurut golongan darah ABO pendonor.',
                    'drilldown' => $drill('donors.view', 'Filter pendonor', 'donors.index'),
                    'points' => $byBloodGroup,
                ],
                [
                    'key' => 'donations_per_period',
                    'title' => "Jumlah Donasi Berhasil ({$granLabel})",
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'COUNT(donations.id) berstatus completed per interval waktu.',
                    'drilldown' => $drill('donations.view', 'Lihat pengambilan darah', 'donations.index'),
                    'points' => $donationPeriodPoints,
                ],
                [
                    'key' => 'distribution_by_month',
                    'title' => 'Distribusi Komponen per Bulan',
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'Jumlah kantong berstatus dispatched berdasarkan waktu serah terima sah (blood_dispatches.dispatched_at).',
                    'drilldown' => $drill('distribution-reports.view', 'Buka laporan distribusi', 'requests.report', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
                    'points' => $distByMonth,
                ],
                [
                    'key' => 'distribution_by_hospital',
                    'title' => 'Distribusi per Rumah Sakit',
                    'kind' => 'horizontal',
                    'period_label' => $periodLabel,
                    'definition' => 'Ranking rumah sakit berdasarkan jumlah kantong terkirim dari transaksi serah terima yang sah.',
                    'drilldown' => $drill('distribution-reports.view', 'Rincian per RS', 'requests.report', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
                    'points' => $distByHospital,
                ],
                [
                    'key' => 'distribution_by_component_group',
                    'title' => 'Distribusi per Komponen & Golongan',
                    'kind' => 'horizontal',
                    'period_label' => $periodLabel,
                    'definition' => 'Jumlah kantong tersalurkan berdasarkan kombinasi jenis komponen dan golongan darah.',
                    'drilldown' => $drill('blood-requests.view', 'Lihat daftar permintaan', 'requests.index'),
                    'points' => $distByCompGroup,
                ],
                [
                    'key' => 'request_status_breakdown',
                    'title' => 'Status Permintaan Darah',
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'Sebaran permintaan darah masuk menurut status pemenuhan (terpenuhi, sebagian, ditolak/batal, proses).',
                    'drilldown' => $drill('blood-requests.view', 'Kelola permintaan darah', 'requests.index'),
                    'points' => $requestStatusBuckets,
                ],
                [
                    'key' => 'stock_flow_and_available',
                    'title' => 'Stok Masuk, Keluar & Tersedia',
                    'kind' => 'bar',
                    'period_label' => $periodLabel,
                    'definition' => 'Masuk = produksi + retur; Keluar = distribusi + pemusnahan pada periode; Tersedia = kantong rilis belum kedaluwarsa saat ini.',
                    'drilldown' => $drill('blood-stock.view', 'Dashboard stok darah', 'stock.dashboard'),
                    'points' => [
                        ['label' => 'Stok Masuk', 'value' => $stockIn],
                        ['label' => 'Stok Keluar', 'value' => $stockOut],
                        ['label' => 'Tersedia Saat Ini', 'value' => $stockAvailable],
                    ],
                ],
                [
                    'key' => 'target_vs_realization',
                    'title' => 'Target vs Realisasi (Disetujui)',
                    'kind' => 'comparison',
                    'period_label' => $periodLabel,
                    'definition' => 'Perbandingan target yang disetujui terhadap realisasi aktual indikator donor, distribusi, dan kegiatan.',
                    'drilldown' => $drill('targets.view', 'Dashboard target', 'targets.index'),
                    'points' => $targets,
                ],
                [
                    'key' => 'activities_by_category',
                    'title' => 'Kegiatan per Kategori',
                    'kind' => 'horizontal',
                    'period_label' => $periodLabel,
                    'definition' => 'Jumlah kegiatan yang dijadwalkan dalam periode berdasarkan kategori kegiatan.',
                    'drilldown' => $drill('activities.view', 'Lihat daftar kegiatan', 'activities.index'),
                    'points' => $activitiesByCategory,
                ],
                [
                    'key' => 'logistics_usage',
                    'title' => 'Penggunaan Barang Logistik',
                    'kind' => 'horizontal',
                    'period_label' => $periodLabel,
                    'definition' => 'Total kuantitas keluar (pengeluaran/pemakaian/write-off) dari ledger logistik; saat ini ada '.$lowStockItems.' barang di bawah stok minimum.',
                    'drilldown' => $drill('logistic-stock.view', 'Laporan logistik', 'logistics.reports.index'),
                    'points' => $logisticUsage,
                ],
            ],
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  callable(Collection<int, object>): int  $aggregator
     * @return list<array{label: string, value: int}>
     */
    protected function bucketSeries(Collection $rows, string $granularity, string $column, callable $aggregator): array
    {
        return $rows
            ->groupBy(function (object $row) use ($granularity, $column): string {
                $dt = Carbon::parse($row->{$column});

                return match ($granularity) {
                    'month' => $dt->format('Y-m'),
                    'week' => $dt->copy()->startOfWeek()->format('Y-m-d'),
                    default => $dt->format('Y-m-d'),
                };
            })
            ->sortKeys()
            ->map(function (Collection $group, string $key) use ($granularity, $aggregator): array {
                $dt = $granularity === 'month' ? Carbon::parse($key.'-01') : Carbon::parse($key);
                $label = match ($granularity) {
                    'month' => $dt->locale('id')->translatedFormat('M Y'),
                    'week' => 'Mg '.$dt->format('d/m'),
                    default => $dt->format('d/m'),
                };

                return ['label' => $label, 'value' => $aggregator($group)];
            })
            ->values()
            ->all();
    }
}
