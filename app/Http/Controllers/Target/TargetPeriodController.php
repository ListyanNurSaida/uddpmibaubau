<?php

namespace App\Http\Controllers\Target;

use App\Http\Controllers\Controller;
use App\Http\Requests\Target\StoreTargetPeriodRequest;
use App\Models\TargetPeriod;
use App\Services\Settings\SettingsRepository;
use App\Services\Target\TargetPeriodService;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TargetPeriodController extends Controller
{
    public function index(Request $request, TargetPeriodService $periodService): Response
    {
        Gate::authorize('targets.view');

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['code', 'name', 'period_type', 'starts_on', 'status'],
            searchable: ['code', 'name'],
            defaultSort: 'starts_on',
            defaultDirection: 'desc',
        );

        $periodType = $request->string('period_type')->toString();

        $query = TargetPeriod::query()
            ->withCount(['targets', 'activities'])
            ->when(in_array($periodType, array_keys(config('targets.period_types')), true), fn ($q) => $q->where('period_type', $periodType));

        $periods = $table->apply($query)->through(fn (TargetPeriod $period) => [
            'id' => $period->id,
            'code' => $period->code,
            'name' => $period->name,
            'period_type' => $period->period_type,
            'period_type_label' => config("targets.period_types.{$period->period_type}", $period->period_type),
            'starts_on' => $period->starts_on?->toDateString(),
            'ends_on' => $period->ends_on?->toDateString(),
            'week_starts_on' => $period->week_starts_on,
            'status' => $period->status,
            'status_label' => config("targets.period_statuses.{$period->status}", $period->status),
            'targets_count' => $period->targets_count,
            'activities_count' => $period->activities_count,
            'notes' => $period->notes,
        ]);

        return Inertia::render('targets/periods', [
            'periods' => $periods,
            'filters' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $request->input('per_page'),
                'period_type' => $periodType ?: null,
            ],
            'weekStartsOn' => $periodService->weekStartsOn(),
            'weekDays' => config('targets.week_days'),
            'periodTypes' => config('targets.period_types'),
            'timezone' => config('app.timezone'),
            'can' => [
                'create' => $request->user()->can('targets.create'),
                'update' => $request->user()->can('targets.update'),
                'configureWeek' => $request->user()->can('targets.approve') || $request->user()->can('system-settings.update'),
            ],
        ]);
    }

    public function store(StoreTargetPeriodRequest $request, TargetPeriodService $periodService): RedirectResponse
    {
        $period = $periodService->create($request->validated(), $request->user());

        return back()->with('success', "Periode target \"{$period->name}\" berhasil dibuat.");
    }

    public function updateStatus(Request $request, TargetPeriod $period, TargetPeriodService $periodService): RedirectResponse
    {
        Gate::authorize('targets.update');

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(config('targets.period_statuses')))],
        ]);

        $periodService->setStatus($period, $validated['status'], $request->user());

        return back()->with('success', 'Status periode target diperbarui.');
    }

    public function updateWeekStart(Request $request, SettingsRepository $settings): RedirectResponse
    {
        abort_unless($request->user()->can('targets.approve') || $request->user()->can('system-settings.update'), 403);

        $validated = $request->validate([
            'week_starts_on' => ['required', 'integer', Rule::in(array_keys(config('targets.week_days')))],
        ], attributes: ['week_starts_on' => 'hari awal minggu']);

        $settings->setMany(['udd.targets.week_starts_on' => (int) $validated['week_starts_on']], $request->user(), 'targets.week_start_updated');
        config(['udd.targets.week_starts_on' => (int) $validated['week_starts_on']]);

        return back()->with('success', 'Konfigurasi awal minggu target diperbarui.');
    }
}
