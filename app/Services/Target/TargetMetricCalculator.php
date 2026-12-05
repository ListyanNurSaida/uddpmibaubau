<?php

namespace App\Services\Target;

use App\Models\Activity;
use App\Models\Target;
use App\Models\TargetPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung realisasi, persentase capaian, selisih, dan tren periode
 * berdasarkan definisi metrik baku di config('targets.metrics').
 */
class TargetMetricCalculator
{
    /**
     * @return array<string, mixed>
     */
    public function evaluate(Target $target): array
    {
        $target->loadMissing(['period', 'scopeWorkUnit', 'scopeCategory']);
        $metric = config("targets.metrics.{$target->metric_key}", []);
        $actual = $this->actualFor($target, $target->period);

        return $this->formatEvaluation($target, $actual, $metric);
    }

    /**
     * @param  Collection<int, Target>  $targets
     * @return list<array<string, mixed>>
     */
    public function evaluateMany(Collection $targets): array
    {
        return $targets->map(fn (Target $target) => $this->evaluate($target))->values()->all();
    }

    /**
     * Tren capaian across 6 periode terakhir untuk satu jenis periode (weekly/monthly).
     *
     * @return list<array{period_id: int, code: string, name: string, target_total: float, actual_total: float, achievement_rate: float}>
     */
    public function trend(string $periodType, ?string $metricKey = null, int $limit = 6): array
    {
        $periods = TargetPeriod::query()
            ->where('period_type', $periodType)
            ->orderByDesc('starts_on')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        if ($periods->isEmpty()) {
            return [];
        }

        $targetsByPeriod = Target::query()
            ->with(['period', 'scopeWorkUnit', 'scopeCategory'])
            ->whereIn('target_period_id', $periods->pluck('id'))
            ->where('status', 'approved')
            ->when($metricKey, fn ($q) => $q->where('metric_key', $metricKey))
            ->get()
            ->groupBy('target_period_id');

        return $periods->map(function (TargetPeriod $period) use ($targetsByPeriod): array {
            $items = $targetsByPeriod->get($period->id, collect());
            $evaluated = $items->map(fn (Target $t) => $this->evaluate($t));

            $targetTotal = round((float) $evaluated->sum('target_value'), 2);
            $actualTotal = round((float) $evaluated->sum('actual_value'), 2);
            $avgAchievement = $evaluated->isNotEmpty()
                ? round((float) $evaluated->avg('achievement_pct'), 1)
                : 0.0;

            return [
                'period_id' => $period->id,
                'code' => $period->code,
                'name' => $period->name,
                'target_total' => $targetTotal,
                'actual_total' => $actualTotal,
                'achievement_rate' => $avgAchievement,
            ];
        })->all();
    }

    public function actualFor(Target $target, TargetPeriod $period): float
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $from = Carbon::parse($period->starts_on->toDateString(), $timezone)->startOfDay();
        $to = Carbon::parse($period->ends_on->toDateString(), $timezone)->endOfDay();

        return match ($target->metric_key) {
            'donor_total' => (float) DB::table('donations')
                ->where('status', 'completed')
                ->whereBetween('started_at', [$from, $to])
                ->distinct()
                ->count('donor_id'),

            'donor_voluntary' => (float) DB::table('donations')
                ->where('status', 'completed')
                ->where('category', 'voluntary')
                ->whereBetween('started_at', [$from, $to])
                ->count(),

            'donor_replacement' => (float) DB::table('donations')
                ->where('status', 'completed')
                ->where('category', 'replacement')
                ->whereBetween('started_at', [$from, $to])
                ->count(),

            'donation_completed' => (float) DB::table('donations')
                ->where('status', 'completed')
                ->whereBetween('started_at', [$from, $to])
                ->count(),

            'donor_blood_group' => (float) DB::table('donations')
                ->join('donors', 'donors.id', '=', 'donations.donor_id')
                ->where('donations.status', 'completed')
                ->whereBetween('donations.started_at', [$from, $to])
                ->when($target->scope_blood_group, fn ($q) => $q->where('donors.blood_group', $target->scope_blood_group))
                ->when($target->scope_rhesus, fn ($q) => $q->where('donors.rhesus', $target->scope_rhesus))
                ->count('donations.id'),

            'donor_location' => (float) DB::table('donations')
                ->where('status', 'completed')
                ->whereBetween('started_at', [$from, $to])
                ->when($target->scope_location, function ($q) use ($target): void {
                    $term = '%'.addcslashes($target->scope_location, '%_\\').'%';
                    $q->where(fn ($sub) => $sub->where('location_name', 'like', $term)->orWhere('location_type', $target->scope_location));
                })
                ->count(),

            'distribution_units' => (float) DB::table('blood_request_allocations')
                ->join('blood_dispatches', 'blood_dispatches.id', '=', 'blood_request_allocations.dispatch_id')
                ->where('blood_request_allocations.status', 'dispatched')
                ->whereBetween('blood_dispatches.dispatched_at', [$from, $to])
                ->count('blood_request_allocations.id'),

            'distribution_hospitals' => (float) DB::table('blood_dispatches')
                ->whereNotNull('hospital_id')
                ->whereBetween('dispatched_at', [$from, $to])
                ->distinct()
                ->count('hospital_id'),

            'request_response_minutes' => $this->averageResponseMinutes($from, $to),

            'request_fulfillment_rate' => $this->fulfillmentRate($from, $to),

            'activity_count' => (float) Activity::query()
                ->whereIn('status', ['published', 'archived'])
                ->whereBetween('starts_at', [$from, $to])
                ->when($target->scope_category_id, fn ($q) => $q->where('category_id', $target->scope_category_id))
                ->count(),

            'quality_indicator' => (float) ($target->manual_actual_value ?? 0),

            default => 0.0,
        };
    }

    protected function averageResponseMinutes(Carbon $from, Carbon $to): float
    {
        $rows = DB::table('blood_requests')
            ->whereNotNull('verified_at')
            ->whereBetween('verified_at', [$from, $to])
            ->get(['created_at', 'verified_at']);

        if ($rows->isEmpty()) {
            return 0.0;
        }

        $totalMinutes = $rows->sum(function (object $row): float {
            $created = Carbon::parse($row->created_at);
            $verified = Carbon::parse($row->verified_at);

            return max(0.0, (float) $created->diffInMinutes($verified));
        });

        return round($totalMinutes / $rows->count(), 1);
    }

    protected function fulfillmentRate(Carbon $from, Carbon $to): float
    {
        $totals = DB::table('blood_request_items')
            ->join('blood_requests', 'blood_requests.id', '=', 'blood_request_items.blood_request_id')
            ->whereIn('blood_requests.status', ['approved', 'partially_fulfilled', 'fulfilled', 'closed'])
            ->whereBetween('blood_requests.created_at', [$from, $to])
            ->selectRaw('COALESCE(SUM(blood_request_items.quantity), 0) as requested_qty, COALESCE(SUM(blood_request_items.dispatched_quantity), 0) as dispatched_qty')
            ->first();

        $requested = (float) ($totals->requested_qty ?? 0);
        $dispatched = (float) ($totals->dispatched_qty ?? 0);

        if ($requested <= 0) {
            return 0.0;
        }

        return round(min(100.0, ($dispatched / $requested) * 100), 1);
    }

    /**
     * @param  array<string, mixed>  $metric
     * @return array<string, mixed>
     */
    protected function formatEvaluation(Target $target, float $actual, array $metric): array
    {
        $targetVal = (float) $target->target_value;
        $isAtMost = $target->comparison_mode === 'at_most';
        $variance = round($actual - $targetVal, 2);

        if ($isAtMost) {
            // Untuk metrik maksimal (mis. waktu respons), tercapai bila actual <= target.
            if ($targetVal <= 0) {
                $pct = $actual <= 0 ? 100.0 : 0.0;
            } elseif ($actual <= 0) {
                $pct = 100.0;
            } else {
                $pct = $actual <= $targetVal ? 100.0 : round(($targetVal / $actual) * 100, 1);
            }
            $achieved = $actual <= $targetVal;
            $status = $achieved ? 'achieved' : ($pct >= 75 ? 'on_track' : 'behind');
        } else {
            $pct = $targetVal > 0 ? round(($actual / $targetVal) * 100, 1) : ($actual > 0 ? 100.0 : 0.0);
            $achieved = $actual >= $targetVal;
            $status = $achieved ? 'achieved' : ($pct >= 75 ? 'on_track' : 'behind');
        }

        return [
            'id' => $target->id,
            'target_period_id' => $target->target_period_id,
            'period_name' => $target->period?->name,
            'period_type' => $target->period?->period_type,
            'metric_key' => $target->metric_key,
            'metric_label' => $metric['label'] ?? $target->metric_key,
            'group' => $metric['group'] ?? 'donor',
            'group_label' => $metric['group_label'] ?? 'Donor',
            'formula' => $metric['formula'] ?? '',
            'is_manual' => (bool) ($metric['is_manual'] ?? false),
            'title' => $target->title,
            'scope_label' => $target->scopeLabel(),
            'unit' => $target->unit,
            'comparison_mode' => $target->comparison_mode,
            'target_value' => $targetVal,
            'actual_value' => round($actual, 2),
            'variance' => $variance,
            'achievement_pct' => min(999.9, max(0.0, $pct)),
            'achieved' => $achieved,
            'progress_status' => $status,
            'version' => $target->version,
            'status' => $target->status,
            'status_label' => config("targets.target_statuses.{$target->status}", $target->status),
        ];
    }
}
