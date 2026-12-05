<?php

namespace App\Http\Controllers\Target;

use App\Actions\Target\TargetWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Target\StoreTargetRequest;
use App\Models\ReferenceItem;
use App\Models\Target;
use App\Models\TargetPeriod;
use App\Models\TargetRevision;
use App\Models\WorkUnit;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\TabularExporter;
use App\Services\Target\TargetMetricCalculator;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TargetController extends Controller
{
    public function index(Request $request, TargetMetricCalculator $calculator): Response
    {
        Gate::authorize('targets.view');

        $periods = TargetPeriod::query()->orderByDesc('starts_on')->get(['id', 'code', 'name', 'period_type', 'starts_on', 'ends_on', 'status']);

        $periodId = $request->integer('period_id') ?: null;
        $periodType = $request->string('period_type')->toString();
        $group = $request->string('group')->toString();
        $status = $request->string('status')->toString();

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['title', 'metric_key', 'target_value', 'status', 'version', 'created_at'],
            searchable: ['title', 'metric_key', 'scope_location'],
            defaultSort: 'created_at',
            defaultDirection: 'desc',
        );

        $baseQuery = Target::query()
            ->with(['period', 'scopeWorkUnit', 'scopeCategory'])
            ->when($periodId, fn (Builder $q) => $q->where('target_period_id', $periodId))
            ->when(in_array($periodType, array_keys(config('targets.period_types')), true), fn (Builder $q) => $q->whereHas('period', fn ($p) => $p->where('period_type', $periodType)))
            ->when($group !== '', function (Builder $q) use ($group): void {
                $keys = collect(config('targets.metrics'))->filter(fn ($m) => ($m['group'] ?? '') === $group)->keys()->all();
                $q->whereIn('metric_key', $keys ?: ['__none__']);
            })
            ->when(in_array($status, array_keys(config('targets.target_statuses')), true), fn (Builder $q) => $q->where('status', $status));

        // Ringkasan dari seluruh target sesuai filter aktif (bukan hanya halaman saat ini).
        $allEvaluated = $calculator->evaluateMany((clone $baseQuery)->get());
        $approvedItems = collect($allEvaluated)->where('status', 'approved');
        $achievedCount = $approvedItems->where('achieved', true)->count();

        $targets = $table->apply($baseQuery)->through(fn (Target $target) => $calculator->evaluate($target));

        return Inertia::render('targets/index', [
            'targets' => $targets,
            'periods' => $periods->map(fn (TargetPeriod $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'period_type' => $p->period_type,
                'starts_on' => $p->starts_on?->toDateString(),
                'ends_on' => $p->ends_on?->toDateString(),
            ]),
            'summary' => [
                'total' => count($allEvaluated),
                'approved' => $approvedItems->count(),
                'achieved' => $achievedCount,
                'avg_achievement_pct' => $approvedItems->isNotEmpty() ? round((float) $approvedItems->avg('achievement_pct'), 1) : 0,
            ],
            'trends' => [
                'weekly' => $calculator->trend('weekly'),
                'monthly' => $calculator->trend('monthly'),
            ],
            'metricDefinitions' => collect(config('targets.metrics'))->map(fn ($m, $key) => [
                'key' => $key,
                'label' => $m['label'],
                'group_label' => $m['group_label'],
                'unit' => $m['unit'],
                'formula' => $m['formula'],
            ])->values(),
            'filters' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $request->input('per_page'),
                'period_id' => $periodId,
                'period_type' => $periodType ?: null,
                'group' => $group ?: null,
                'status' => $status ?: null,
            ],
            'options' => [
                'period_types' => config('targets.period_types'),
                'statuses' => config('targets.target_statuses'),
                'groups' => ['donor' => 'Donor', 'distribution' => 'Distribusi & Pelayanan', 'activity' => 'Kegiatan', 'quality' => 'Indikator Mutu'],
            ],
            'can' => [
                'create' => $request->user()->can('targets.create'),
                'export' => $request->user()->can('targets.export'),
                'print' => $request->user()->can('targets.print'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('targets.create');

        return Inertia::render('targets/form', $this->formProps());
    }

    public function store(StoreTargetRequest $request, TargetWorkflow $workflow): RedirectResponse
    {
        $target = $workflow->create($request->validated(), $request->user());

        return to_route('targets.show', $target)->with('success', 'Target berhasil dibuat sebagai draf.');
    }

    public function show(Request $request, Target $target, TargetMetricCalculator $calculator): Response
    {
        Gate::authorize('targets.view');

        $target->load(['period', 'scopeWorkUnit', 'scopeCategory', 'creator', 'approver', 'revisions.requester', 'revisions.approver', 'activities.category']);

        return Inertia::render('targets/show', [
            'target' => $calculator->evaluate($target),
            'detail' => [
                'definition_note' => $target->definition_note,
                'approval_note' => $target->approval_note,
                'approved_at' => $target->approved_at?->toIso8601String(),
                'approver_name' => $target->approver?->name,
                'creator_name' => $target->creator?->name,
                'manual_actual_value' => $target->manual_actual_value,
                'period_starts_on' => $target->period?->starts_on?->toDateString(),
                'period_ends_on' => $target->period?->ends_on?->toDateString(),
            ],
            'revisions' => $target->revisions->map(fn (TargetRevision $r) => [
                'id' => $r->id,
                'version' => $r->version,
                'previous_value' => $r->previous_value,
                'new_value' => $r->new_value,
                'change_reason' => $r->change_reason,
                'approval_note' => $r->approval_note,
                'status' => $r->status,
                'requester_name' => $r->requester?->name ?? '—',
                'approver_name' => $r->approver?->name,
                'approved_at' => $r->approved_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
            ]),
            'activities' => $target->activities->map(fn ($a) => [
                'id' => $a->id,
                'code' => $a->code,
                'title' => $a->title,
                'category' => $a->category?->name ?? '—',
                'starts_at' => $a->starts_at?->toIso8601String(),
                'status' => $a->status,
                'status_label' => config("targets.activity_statuses.{$a->status}", $a->status),
                'actual_participants' => $a->actual_participants,
                'actual_bags' => $a->actual_bags,
            ]),
            'can' => [
                'update' => $request->user()->can('targets.update'),
                'approve' => $request->user()->can('targets.approve'),
                'reject' => $request->user()->can('targets.reject'),
            ],
        ]);
    }

    public function edit(Target $target): Response
    {
        Gate::authorize('targets.update');
        abort_unless($target->canEditDirectly(), 422, 'Target yang sudah disetujui diubah melalui usulan revisi.');

        return Inertia::render('targets/form', $this->formProps($target));
    }

    public function update(StoreTargetRequest $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        $workflow->update($target, $request->validated(), $request->user());

        return to_route('targets.show', $target)->with('success', 'Perubahan target disimpan.');
    }

    public function submit(Request $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.update');
        $workflow->submit($target, $request->user());

        return back()->with('success', 'Target diajukan untuk persetujuan.');
    }

    public function approve(Request $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->approve($target, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Target disetujui.');
    }

    public function reject(Request $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penolakan']);
        $workflow->reject($target, $validated['reason'], $request->user());

        return back()->with('success', 'Target ditolak.');
    }

    public function requestRevision(Request $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.update');

        $validated = $request->validate([
            'new_value' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'change_reason' => ['required', 'string', 'max:500'],
        ], attributes: ['new_value' => 'nilai target baru', 'change_reason' => 'alasan perubahan']);

        $workflow->requestRevision($target, (float) $validated['new_value'], $validated['change_reason'], $request->user());

        return back()->with('success', 'Usulan revisi target dikirim untuk persetujuan.');
    }

    public function approveRevision(Request $request, TargetRevision $revision, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->approveRevision($revision, $validated['note'] ?? null, $request->user());

        return back()->with('success', "Revisi target ke versi {$revision->version} disetujui.");
    }

    public function rejectRevision(Request $request, TargetRevision $revision, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penolakan']);
        $workflow->rejectRevision($revision, $validated['reason'], $request->user());

        return back()->with('success', 'Usulan revisi target ditolak.');
    }

    public function updateManualActual(Request $request, Target $target, TargetWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('targets.update');
        $validated = $request->validate(['manual_actual_value' => ['required', 'numeric', 'min:0', 'max:99999999']], attributes: ['manual_actual_value' => 'capaian aktual']);
        $workflow->updateManualActual($target, (float) $validated['manual_actual_value'], $request->user());

        return back()->with('success', 'Capaian indikator mutu diperbarui.');
    }

    public function export(Request $request, TargetMetricCalculator $calculator, AuditLogger $auditLogger, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('targets.export');

        $periodId = $request->integer('period_id') ?: null;
        $periodType = $request->string('period_type')->toString();
        $group = $request->string('group')->toString();
        $status = $request->string('status')->toString();
        $search = $request->filled('search') ? mb_substr(trim($request->string('search')->toString()), 0, 100) : null;

        $rows = Target::query()
            ->with(['period', 'scopeWorkUnit', 'scopeCategory'])
            ->when($periodId, fn (Builder $q) => $q->where('target_period_id', $periodId))
            ->when(in_array($periodType, array_keys(config('targets.period_types')), true), fn (Builder $q) => $q->whereHas('period', fn ($p) => $p->where('period_type', $periodType)))
            ->when($group !== '', function (Builder $q) use ($group): void {
                $keys = collect(config('targets.metrics'))->filter(fn ($m) => ($m['group'] ?? '') === $group)->keys()->all();
                $q->whereIn('metric_key', $keys ?: ['__none__']);
            })
            ->when(in_array($status, array_keys(config('targets.target_statuses')), true), fn (Builder $q) => $q->where('status', $status))
            ->when($search !== null, function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($sub) => $sub->where('title', 'like', $term)->orWhere('metric_key', 'like', $term)->orWhere('scope_location', 'like', $term));
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Target $t) => $calculator->evaluate($t));

        $format = $exporter->resolveFormat($request, 'csv');
        $auditLogger->log('targets.exported', metadata: ['format' => $format, 'count' => $rows->count(), 'period_id' => $periodId, 'status' => $status]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'target-pencapaian',
            title: 'Target & Pencapaian UDD',
            headers: ['Periode', 'Jenis Periode', 'Indikator', 'Judul Target', 'Cakupan', 'Satuan', 'Target', 'Realisasi', 'Selisih', 'Capaian (%)', 'Versi', 'Status'],
            rows: $rows->map(fn ($row) => [
                $row['period_name'],
                config("targets.period_types.{$row['period_type']}", $row['period_type']),
                $row['metric_label'],
                $row['title'],
                $row['scope_label'] ?: '-',
                $row['unit'],
                $row['target_value'],
                $row['actual_value'],
                $row['variance'],
                $row['achievement_pct'],
                'v'.$row['version'],
                $row['status_label'],
            ]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function formProps(?Target $target = null): array
    {
        return [
            'target' => $target ? [
                'id' => $target->id,
                'target_period_id' => $target->target_period_id,
                'metric_key' => $target->metric_key,
                'title' => $target->title,
                'unit' => $target->unit,
                'comparison_mode' => $target->comparison_mode,
                'target_value' => $target->target_value,
                'scope_blood_group' => $target->scope_blood_group ?? '',
                'scope_rhesus' => $target->scope_rhesus ?? '',
                'scope_location' => $target->scope_location ?? '',
                'scope_work_unit_id' => $target->scope_work_unit_id ? (string) $target->scope_work_unit_id : '',
                'scope_category_id' => $target->scope_category_id ? (string) $target->scope_category_id : '',
                'definition_note' => $target->definition_note ?? '',
            ] : null,
            'periods' => TargetPeriod::query()->where('status', 'open')->orderByDesc('starts_on')->get(['id', 'code', 'name', 'period_type']),
            'metrics' => collect(config('targets.metrics'))->map(fn ($m, $key) => ['key' => $key] + $m)->values(),
            'comparisonModes' => config('targets.comparison_modes'),
            'bloodGroups' => config('stock.abo', ['A', 'B', 'AB', 'O']),
            'workUnits' => WorkUnit::query()->orderBy('name')->get(['id', 'name']),
            'activityCategories' => ReferenceItem::query()->ofType('activity-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
