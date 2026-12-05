<?php

namespace App\Http\Controllers\Activity;

use App\Actions\Activity\ActivityWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\StoreActivityRequest;
use App\Models\Activity;
use App\Models\ActivityApproval;
use App\Models\ActivityMedia;
use App\Models\Employee;
use App\Models\ReferenceItem;
use App\Models\Target;
use App\Models\TargetPeriod;
use App\Services\Audit\AuditLogger;
use App\Services\Reporting\TabularExporter;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('activities.view');

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['code', 'title', 'starts_at', 'location_name', 'status'],
            searchable: ['code', 'title', 'location_name', 'responsible_name'],
            defaultSort: 'starts_at',
            defaultDirection: 'desc',
        );

        $query = $this->filteredQuery($request);

        $activities = $table->apply($query)->through(fn (Activity $a) => [
            'id' => $a->id,
            'code' => $a->code,
            'title' => $a->title,
            'category' => $a->category?->name ?? '—',
            'activity_type' => $a->activity_type,
            'activity_type_label' => config("targets.activity_types.{$a->activity_type}", $a->activity_type),
            'is_donor_schedule' => $a->is_donor_schedule,
            'starts_at' => $a->starts_at?->toIso8601String(),
            'ends_at' => $a->ends_at?->toIso8601String(),
            'location_name' => $a->location_name,
            'responsible' => $a->responsibleLabel(),
            'target_period' => $a->targetPeriod?->name,
            'target_participants' => $a->target_participants,
            'actual_participants' => $a->actual_participants,
            'target_bags' => $a->target_bags,
            'actual_bags' => $a->actual_bags,
            'media_count' => $a->media_count ?? 0,
            'status' => $a->status,
            'status_label' => config("targets.activity_statuses.{$a->status}", $a->status),
        ]);

        return Inertia::render('activities/index', [
            'activities' => $activities,
            'filters' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $request->input('per_page'),
                'status' => $request->string('status')->toString() ?: null,
                'category_id' => $request->integer('category_id') ?: null,
                'target_period_id' => $request->integer('target_period_id') ?: null,
                'from' => $request->string('from')->toString() ?: null,
                'to' => $request->string('to')->toString() ?: null,
            ],
            'options' => [
                'statuses' => config('targets.activity_statuses'),
                'categories' => ReferenceItem::query()->ofType('activity-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
                'periods' => TargetPeriod::query()->orderByDesc('starts_on')->get(['id', 'name']),
            ],
            'can' => [
                'create' => $request->user()->can('activities.create'),
                'export' => $request->user()->can('activities.export'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('activities.create');

        return Inertia::render('activities/form', $this->formProps());
    }

    public function store(StoreActivityRequest $request, ActivityWorkflow $workflow): RedirectResponse
    {
        $activity = $workflow->create($request->validated(), $request->user());

        return to_route('activities.show', $activity)->with('success', "Kegiatan \"{$activity->title}\" berhasil dibuat.");
    }

    public function show(Request $request, Activity $activity): Response
    {
        Gate::authorize('activities.view');

        $activity->load([
            'category', 'targetPeriod', 'target', 'responsibleEmployee', 'creator',
            'media.consentUser', 'approvals.actor',
        ]);

        return Inertia::render('activities/show', [
            'activity' => [
                'id' => $activity->id,
                'code' => $activity->code,
                'title' => $activity->title,
                'slug' => $activity->slug,
                'category' => $activity->category?->name ?? '—',
                'activity_type' => $activity->activity_type,
                'activity_type_label' => config("targets.activity_types.{$activity->activity_type}", $activity->activity_type),
                'is_donor_schedule' => $activity->is_donor_schedule,
                'show_on_landing' => $activity->show_on_landing,
                'starts_at' => $activity->starts_at?->toIso8601String(),
                'ends_at' => $activity->ends_at?->toIso8601String(),
                'location_name' => $activity->location_name,
                'address' => $activity->address,
                'responsible' => $activity->responsibleLabel(),
                'target_period' => $activity->targetPeriod ? ['id' => $activity->targetPeriod->id, 'name' => $activity->targetPeriod->name] : null,
                'target' => $activity->target ? ['id' => $activity->target->id, 'title' => $activity->target->title] : null,
                'target_participants' => $activity->target_participants,
                'actual_participants' => $activity->actual_participants,
                'target_bags' => $activity->target_bags,
                'actual_bags' => $activity->actual_bags,
                'plan_summary' => $activity->plan_summary,
                'description' => $activity->description,
                'result_summary' => $activity->result_summary,
                'evaluation_notes' => $activity->evaluation_notes,
                'status' => $activity->status,
                'status_label' => config("targets.activity_statuses.{$activity->status}", $activity->status),
                'published_at' => $activity->published_at?->toIso8601String(),
                'archived_at' => $activity->archived_at?->toIso8601String(),
                'public_url' => $activity->status === 'published' && $activity->show_on_landing ? route('public.news.show', $activity->slug) : null,
            ],
            'media' => $activity->media->map(fn (ActivityMedia $m) => [
                'id' => $m->id,
                'original_name' => $m->original_name,
                'caption' => $m->caption ?? '',
                'description' => $m->description ?? '',
                'sort_order' => $m->sort_order,
                'is_cover' => $m->is_cover,
                'publication_approved' => $m->publication_approved,
                'consent_note' => $m->consent_note ?? '',
                'consent_by_name' => $m->consentUser?->name,
                'consent_at' => $m->consent_at?->toIso8601String(),
                'preview_url' => route('activities.media.show', $m),
            ]),
            'approvals' => $activity->approvals->map(fn (ActivityApproval $ap) => [
                'id' => $ap->id,
                'action' => $ap->action,
                'from_status' => $ap->from_status,
                'to_status' => $ap->to_status,
                'note' => $ap->note,
                'actor_name' => $ap->actor?->name ?? '—',
                'acted_at' => $ap->acted_at?->toIso8601String(),
            ]),
            'can' => [
                'update' => $request->user()->can('activities.update') && $activity->status !== 'archived',
                'approve' => $request->user()->can('activities.approve'),
                'reject' => $request->user()->can('activities.reject'),
            ],
        ]);
    }

    public function edit(Activity $activity): Response
    {
        Gate::authorize('activities.update');
        abort_if($activity->status === 'archived', 422, 'Kegiatan yang diarsipkan tidak dapat diubah.');

        return Inertia::render('activities/form', $this->formProps($activity));
    }

    public function update(StoreActivityRequest $request, Activity $activity, ActivityWorkflow $workflow): RedirectResponse
    {
        $workflow->update($activity, $request->validated(), $request->user());

        return to_route('activities.show', $activity)->with('success', 'Data kegiatan diperbarui.');
    }

    public function submit(Request $request, Activity $activity, ActivityWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('activities.update');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->submit($activity, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Kegiatan diajukan untuk review publikasi.');
    }

    public function publish(Request $request, Activity $activity, ActivityWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('activities.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->publish($activity, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Kegiatan disetujui dan diterbitkan.');
    }

    public function returnToDraft(Request $request, Activity $activity, ActivityWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('activities.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan pengembalian']);
        $workflow->returnToDraft($activity, $validated['reason'], $request->user());

        return back()->with('success', 'Kegiatan dikembalikan ke status draf.');
    }

    public function archive(Request $request, Activity $activity, ActivityWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('activities.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->archive($activity, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Kegiatan diarsipkan.');
    }

    public function export(Request $request, AuditLogger $auditLogger, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('activities.export');

        $search = $request->filled('search') ? mb_substr(trim($request->string('search')->toString()), 0, 100) : null;
        $rows = $this->filteredQuery($request)
            ->when($search !== null, function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($sub) => $sub->where('code', 'like', $term)->orWhere('title', 'like', $term)->orWhere('location_name', 'like', $term)->orWhere('responsible_name', 'like', $term));
            })
            ->orderByDesc('starts_at')
            ->get();

        $format = $exporter->resolveFormat($request, 'csv');
        $auditLogger->log('activities.exported', metadata: ['format' => $format, 'count' => $rows->count(), 'status' => $request->input('status')]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'daftar-kegiatan',
            title: 'Daftar Kegiatan UDD',
            headers: ['Kode', 'Judul', 'Kategori', 'Jenis', 'Mulai', 'Selesai', 'Lokasi', 'Penanggung Jawab', 'Periode Target', 'Target Peserta', 'Realisasi Peserta', 'Target Kantong', 'Realisasi Kantong', 'Status'],
            rows: $rows->map(fn (Activity $a) => [
                $a->code,
                $a->title,
                $a->category?->name ?? '-',
                config("targets.activity_types.{$a->activity_type}", $a->activity_type),
                $a->starts_at?->format('Y-m-d H:i'),
                $a->ends_at?->format('Y-m-d H:i'),
                $a->location_name,
                $a->responsibleLabel(),
                $a->targetPeriod?->name ?? '-',
                $a->target_participants ?? 0,
                $a->actual_participants ?? 0,
                $a->target_bags ?? 0,
                $a->actual_bags ?? 0,
                config("targets.activity_statuses.{$a->status}", $a->status),
            ]),
        );
    }

    /**
     * @return Builder<Activity>
     */
    protected function filteredQuery(Request $request): Builder
    {
        $status = $request->string('status')->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $periodId = $request->integer('target_period_id') ?: null;
        $from = $request->date('from');
        $to = $request->date('to');

        return Activity::query()
            ->with(['category', 'targetPeriod', 'responsibleEmployee'])
            ->withCount('media')
            ->when(in_array($status, array_keys(config('targets.activity_statuses')), true), fn (Builder $q) => $q->where('status', $status))
            ->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->when($periodId, fn (Builder $q) => $q->where('target_period_id', $periodId))
            ->when($from, fn (Builder $q) => $q->where('starts_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn (Builder $q) => $q->where('starts_at', '<=', $to->copy()->endOfDay()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function formProps(?Activity $activity = null): array
    {
        return [
            'activity' => $activity ? [
                'id' => $activity->id,
                'title' => $activity->title,
                'category_id' => $activity->category_id ? (string) $activity->category_id : '',
                'target_period_id' => $activity->target_period_id ? (string) $activity->target_period_id : '',
                'target_id' => $activity->target_id ? (string) $activity->target_id : '',
                'responsible_employee_id' => $activity->responsible_employee_id ? (string) $activity->responsible_employee_id : '',
                'responsible_name' => $activity->responsible_name ?? '',
                'activity_type' => $activity->activity_type,
                'is_donor_schedule' => $activity->is_donor_schedule,
                'starts_at' => $activity->starts_at?->format('Y-m-d\TH:i') ?? '',
                'ends_at' => $activity->ends_at?->format('Y-m-d\TH:i') ?? '',
                'location_name' => $activity->location_name,
                'address' => $activity->address ?? '',
                'target_participants' => $activity->target_participants !== null ? (string) $activity->target_participants : '',
                'actual_participants' => $activity->actual_participants !== null ? (string) $activity->actual_participants : '',
                'target_bags' => $activity->target_bags !== null ? (string) $activity->target_bags : '',
                'actual_bags' => $activity->actual_bags !== null ? (string) $activity->actual_bags : '',
                'plan_summary' => $activity->plan_summary ?? '',
                'description' => $activity->description ?? '',
                'result_summary' => $activity->result_summary ?? '',
                'evaluation_notes' => $activity->evaluation_notes ?? '',
                'show_on_landing' => $activity->show_on_landing,
            ] : null,
            'categories' => ReferenceItem::query()->ofType('activity-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'periods' => TargetPeriod::query()->orderByDesc('starts_on')->get(['id', 'code', 'name']),
            'targets' => Target::query()->with('period:id,name')->orderByDesc('id')->get(['id', 'target_period_id', 'title']),
            'employees' => Employee::query()->orderBy('name')->get(['id', 'name']),
            'activityTypes' => config('targets.activity_types'),
        ];
    }
}
