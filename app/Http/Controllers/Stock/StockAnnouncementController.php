<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreStockAnnouncementRequest;
use App\Models\Activity;
use App\Models\ReferenceItem;
use App\Models\StockAnnouncement;
use App\Models\StockAnnouncementEvent;
use App\Services\Stock\StockAnnouncementService;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan pengumuman kebutuhan stok darah beserta persetujuan dan tinjauan pemenuhan.
 */
class StockAnnouncementController extends Controller
{
    public function __construct(protected StockAnnouncementService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('stock-announcements.view');
        $this->service->reconcileLifecycle();

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['code', 'title', 'starts_at', 'ends_at', 'status', 'created_at'],
            searchable: ['code', 'title', 'location'],
            defaultSort: 'created_at',
            defaultDirection: 'desc',
        );

        $status = $request->string('status')->toString();
        $query = StockAnnouncement::query()
            ->with(['creator:id,name', 'approver:id,name'])
            ->when(array_key_exists($status, config('stock.announcements.statuses', [])), fn ($q) => $q->where('status', $status));

        $components = ReferenceItem::query()->where('type', 'blood-components')->pluck('code', 'id');

        $records = $table->apply($query)->through(fn (StockAnnouncement $item) => [
            'id' => $item->id,
            'code' => $item->code,
            'title' => $item->title,
            'blood_groups' => (array) $item->blood_groups,
            'components' => collect((array) $item->component_type_ids)->map(fn ($id) => $components->get((int) $id))->filter()->values()->all(),
            'location' => $item->location,
            'starts_at' => $item->starts_at?->toIso8601String(),
            'ends_at' => $item->ends_at?->toIso8601String(),
            'status' => $item->status,
            'status_label' => config("stock.announcements.statuses.{$item->status}", $item->status),
            'is_live' => $item->isCurrentlyPublished(),
            'needs_review_at' => $item->needs_review_at?->toIso8601String(),
            'fulfilled_at' => $item->fulfilled_at?->toIso8601String(),
            'creator' => $item->creator?->name,
            'approver' => $item->approver?->name,
        ]);

        return Inertia::render('stock-announcements/index', [
            'records' => $records,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => [
                'status' => $status,
                'search' => $table->search ?? '',
            ],
            'options' => [
                'statuses' => collect(config('stock.announcements.statuses', []))
                    ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                    ->values()
                    ->all(),
            ],
            'can' => [
                'create' => $request->user()->can('stock-announcements.create'),
                'create_publication' => $request->user()->can('publications.create'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('stock-announcements.create');

        return Inertia::render('stock-announcements/form', [
            'announcement' => null,
            'defaults' => [
                'title' => config('stock.announcements.title_presets.0'),
                'voluntary_call' => config('stock.announcements.default_voluntary_call'),
                'location' => config('udd.address') ?: ('Markas '.config('udd.name')),
                'official_contact_label' => config('udd.name'),
                'official_contact_phone' => config('udd.phone'),
                'official_contact_whatsapp' => config('udd.whatsapp'),
                'starts_at' => now()->format('Y-m-d\TH:i'),
                'ends_at' => now()->addDays(7)->format('Y-m-d\TH:i'),
            ],
            'options' => $this->formOptions(),
        ]);
    }

    public function store(StoreStockAnnouncementRequest $request): RedirectResponse
    {
        $announcement = $this->service->create($request->validated(), $request->user());

        return to_route('stock.announcements.show', $announcement)
            ->with('success', "Draf pengumuman {$announcement->code} disimpan.");
    }

    public function show(Request $request, StockAnnouncement $announcement): Response
    {
        Gate::authorize('stock-announcements.view');
        $this->service->reconcileLifecycle();
        $announcement->refresh()->load(['creator:id,name', 'submitter:id,name', 'approver:id,name', 'archiver:id,name', 'events.user:id,name']);

        $components = ReferenceItem::query()
            ->where('type', 'blood-components')
            ->whereIn('id', (array) $announcement->component_type_ids)
            ->get(['id', 'code', 'name']);

        $schedules = $announcement->include_schedules
            ? Activity::query()
                ->where('status', 'published')
                ->where('show_on_landing', true)
                ->where('is_donor_schedule', true)
                ->when(! empty($announcement->schedule_ids), fn ($q) => $q->whereIn('id', $announcement->schedule_ids))
                ->where('ends_at', '>=', now())
                ->orderBy('starts_at')
                ->limit(4)
                ->get(['id', 'title', 'location_name', 'starts_at', 'ends_at'])
            : collect();

        $user = $request->user();
        $evaluation = $this->service->evaluateFulfillment($announcement);

        return Inertia::render('stock-announcements/show', [
            'announcement' => [
                'id' => $announcement->id,
                'code' => $announcement->code,
                'title' => $announcement->title,
                'blood_groups' => (array) $announcement->blood_groups,
                'components' => $components->map(fn (ReferenceItem $item) => ['id' => $item->id, 'code' => $item->code, 'name' => $item->name])->all(),
                'target_bags' => $announcement->target_bags,
                'message' => $announcement->message,
                'voluntary_call' => $announcement->voluntary_call,
                'location' => $announcement->location,
                'include_schedules' => $announcement->include_schedules,
                'schedules' => $schedules->map(fn (Activity $act) => [
                    'id' => $act->id,
                    'title' => $act->title,
                    'location' => $act->location_name,
                    'starts_at' => $act->starts_at?->toIso8601String(),
                ])->all(),
                'official_contact_label' => $announcement->official_contact_label,
                'official_contact_phone' => $announcement->official_contact_phone,
                'official_contact_whatsapp' => $announcement->official_contact_whatsapp,
                'starts_at' => $announcement->starts_at?->toIso8601String(),
                'ends_at' => $announcement->ends_at?->toIso8601String(),
                'status' => $announcement->status,
                'status_label' => config("stock.announcements.statuses.{$announcement->status}", $announcement->status),
                'is_live' => $announcement->isCurrentlyPublished(),
                'auto_deactivate_when_fulfilled' => $announcement->auto_deactivate_when_fulfilled,
                'needs_review_at' => $announcement->needs_review_at?->toIso8601String(),
                'fulfilled_at' => $announcement->fulfilled_at?->toIso8601String(),
                'approval_note' => $announcement->approval_note,
                'rejection_reason' => $announcement->rejection_reason,
                'archive_reason' => $announcement->archive_reason,
                'creator' => $announcement->creator?->name,
                'submitter' => $announcement->submitter?->name,
                'submitted_at' => $announcement->submitted_at?->toIso8601String(),
                'approver' => $announcement->approver?->name,
                'approved_at' => $announcement->approved_at?->toIso8601String(),
                'archiver' => $announcement->archiver?->name,
                'archived_at' => $announcement->archived_at?->toIso8601String(),
            ],
            'fulfillment' => $evaluation,
            'events' => $announcement->events->sortByDesc('id')->values()->map(fn (StockAnnouncementEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'note' => $event->note,
                'user' => $event->user?->name ?? 'Sistem',
                'created_at' => $event->created_at?->toIso8601String(),
            ])->all(),
            'can' => [
                'edit' => $announcement->canEdit() && ($user->can('stock-announcements.update') || ($announcement->created_by === $user->id && $user->can('stock-announcements.create'))),
                'submit' => $announcement->canEdit() && ($user->can('stock-announcements.update') || ($announcement->created_by === $user->id && $user->can('stock-announcements.create'))),
                'approve' => $announcement->status === 'pending_approval' && $user->can('stock-announcements.approve') && ($user->isSuperAdmin() || $announcement->submitted_by !== $user->id),
                'reject' => $announcement->status === 'pending_approval' && $user->can('stock-announcements.reject'),
                'review' => in_array($announcement->status, ['needs_review', 'approved'], true) && ($user->can('stock-announcements.archive') || $user->can('stock-announcements.approve')),
                'archive' => ! in_array($announcement->status, ['archived', 'expired'], true) && $user->can('stock-announcements.archive'),
                'create_publication' => in_array($announcement->status, ['approved', 'needs_review'], true) && $user->can('publications.create'),
            ],
        ]);
    }

    public function edit(StockAnnouncement $announcement): Response
    {
        Gate::authorize('stock-announcements.update');
        abort_unless($announcement->canEdit(), 422);

        return Inertia::render('stock-announcements/form', [
            'announcement' => [
                'id' => $announcement->id,
                'code' => $announcement->code,
                'title' => $announcement->title,
                'blood_groups' => (array) $announcement->blood_groups,
                'component_type_ids' => array_map('intval', (array) $announcement->component_type_ids),
                'target_bags' => $announcement->target_bags,
                'message' => $announcement->message,
                'voluntary_call' => $announcement->voluntary_call,
                'location' => $announcement->location,
                'include_schedules' => $announcement->include_schedules,
                'schedule_ids' => array_map('intval', (array) $announcement->schedule_ids),
                'official_contact_label' => $announcement->official_contact_label,
                'official_contact_phone' => $announcement->official_contact_phone,
                'official_contact_whatsapp' => $announcement->official_contact_whatsapp,
                'starts_at' => $announcement->starts_at?->format('Y-m-d\TH:i'),
                'ends_at' => $announcement->ends_at?->format('Y-m-d\TH:i'),
                'auto_deactivate_when_fulfilled' => $announcement->auto_deactivate_when_fulfilled,
            ],
            'defaults' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function update(StoreStockAnnouncementRequest $request, StockAnnouncement $announcement): RedirectResponse
    {
        $this->service->update($announcement, $request->validated(), $request->user());

        return to_route('stock.announcements.show', $announcement)
            ->with('success', 'Perubahan pengumuman disimpan.');
    }

    public function submit(Request $request, StockAnnouncement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock-announcements.update') || ($announcement->created_by === $user->id && $user->can('stock-announcements.create')), 403);
        $this->service->submit($announcement, $user);

        return back()->with('success', 'Pengumuman diajukan untuk persetujuan tayang.');
    }

    public function approve(Request $request, StockAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('stock-announcements.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->service->approve($announcement, $request->user(), $validated['note'] ?? null);

        return back()->with('success', 'Pengumuman disetujui dan siap tayang sesuai jadwal.');
    }

    public function reject(Request $request, StockAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('stock-announcements.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penolakan']);
        $this->service->reject($announcement, $request->user(), $validated['reason']);

        return back()->with('success', 'Pengumuman ditolak dan dikembalikan ke penyusun.');
    }

    public function review(Request $request, StockAnnouncement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock-announcements.archive') || $user->can('stock-announcements.approve'), 403);
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['keep', 'archive'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->reviewFulfillment($announcement, $validated['decision'], $user, $validated['note'] ?? null);

        return back()->with('success', $validated['decision'] === 'archive' ? 'Pengumuman diarsipkan setelah tinjauan.' : 'Pengumuman tetap ditayangkan.');
    }

    public function archive(Request $request, StockAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('stock-announcements.archive');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penghentian']);
        $this->service->archive($announcement, $request->user(), $validated['reason']);

        return back()->with('success', 'Pengumuman dihentikan dan diarsipkan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'title_presets' => config('stock.announcements.title_presets', []),
            'blood_groups' => ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'],
            'components' => ReferenceItem::query()->where('type', 'blood-components')->orderBy('code')->get(['id', 'code', 'name']),
            'schedules' => Activity::query()
                ->where('status', 'published')
                ->where('show_on_landing', true)
                ->where('is_donor_schedule', true)
                ->where('ends_at', '>=', now())
                ->orderBy('starts_at')
                ->limit(20)
                ->get(['id', 'title', 'location_name', 'starts_at'])
                ->map(fn (Activity $act) => [
                    'id' => $act->id,
                    'label' => $act->title.' · '.$act->starts_at?->format('d/m/Y H:i').($act->location_name ? ' · '.$act->location_name : ''),
                ])
                ->all(),
        ];
    }
}
