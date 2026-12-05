<?php

namespace App\Services\Activity;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Penyusun laporan kegiatan dan realisasi peserta/kantong darah.
 */
class ActivityReportService
{
    /**
     * @param  array{from?: string|null, to?: string|null, category_id?: int|string|null, status?: string|null, target_period_id?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters): array
    {
        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : today()->startOfMonth();
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : today()->endOfDay();

        $query = Activity::query()
            ->with(['category', 'targetPeriod', 'target', 'responsibleEmployee'])
            ->whereBetween('starts_at', [$from, $to])
            ->when(! empty($filters['category_id']), fn (Builder $q) => $q->where('category_id', $filters['category_id']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['target_period_id']), fn (Builder $q) => $q->where('target_period_id', $filters['target_period_id']))
            ->orderByDesc('starts_at');

        $activities = $query->get();

        $byCategory = $activities
            ->groupBy(fn (Activity $a) => $a->category?->name ?? 'Tanpa kategori')
            ->map(fn ($group, string $label) => [
                'label' => $label,
                'total' => $group->count(),
                'published' => $group->whereIn('status', ['published', 'archived'])->count(),
                'target_participants' => (int) $group->sum('target_participants'),
                'actual_participants' => (int) $group->sum('actual_participants'),
                'target_bags' => (int) $group->sum('target_bags'),
                'actual_bags' => (int) $group->sum('actual_bags'),
            ])
            ->values()
            ->all();

        $byStatus = collect(config('targets.activity_statuses'))
            ->map(fn (string $label, string $key) => [
                'status' => $key,
                'label' => $label,
                'total' => $activities->where('status', $key)->count(),
            ])
            ->values()
            ->all();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'total_activities' => $activities->count(),
                'published_activities' => $activities->whereIn('status', ['published', 'archived'])->count(),
                'donor_schedules' => $activities->where('is_donor_schedule', true)->where('status', 'published')->count(),
                'target_participants' => (int) $activities->sum('target_participants'),
                'actual_participants' => (int) $activities->sum('actual_participants'),
                'target_bags' => (int) $activities->sum('target_bags'),
                'actual_bags' => (int) $activities->sum('actual_bags'),
            ],
            'byCategory' => $byCategory,
            'byStatus' => $byStatus,
            'rows' => $activities->map(fn (Activity $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'title' => $a->title,
                'category' => $a->category?->name ?? '—',
                'activity_type_label' => config("targets.activity_types.{$a->activity_type}", $a->activity_type),
                'starts_at' => $a->starts_at?->toIso8601String(),
                'location_name' => $a->location_name,
                'responsible' => $a->responsibleLabel(),
                'target_period' => $a->targetPeriod?->name ?? '—',
                'target_participants' => $a->target_participants ?? 0,
                'actual_participants' => $a->actual_participants ?? 0,
                'target_bags' => $a->target_bags ?? 0,
                'actual_bags' => $a->actual_bags ?? 0,
                'status' => $a->status,
                'status_label' => config("targets.activity_statuses.{$a->status}", $a->status),
            ])->all(),
        ];
    }
}
