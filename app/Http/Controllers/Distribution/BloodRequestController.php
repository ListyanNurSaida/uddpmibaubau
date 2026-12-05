<?php

namespace App\Http\Controllers\Distribution;

use App\Actions\Distribution\SubmitBloodRequest;
use App\Actions\Distribution\TransitionBloodRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Distribution\BloodRequestFormRequest;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestAttachment;
use App\Models\BloodRequestEvent;
use App\Models\BloodRequestItem;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\RequestTimeline;
use App\Services\Reporting\TabularExporter;
use App\Services\Stock\StockPicker;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BloodRequestController extends Controller
{
    public const TABS = [
        'new' => ['pending_verification', 'submitted'],
        'process' => ['verified', 'approved', 'partially_fulfilled'],
        'done' => ['fulfilled', 'closed'],
        'rejected' => ['rejected', 'cancelled'],
        'all' => [],
    ];

    public function __construct(
        protected TransitionBloodRequest $transitions,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('blood-requests.view');
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'new';

        $records = TableQuery::fromRequest($request, sortable: ['created_at', 'needed_at', 'request_number'], searchable: [], defaultSort: 'created_at', defaultDirection: $tab === 'new' ? 'asc' : 'desc')
            ->apply($this->filtered($request, $tab)->with(['hospital:id,name', 'items.componentType:id,code']));

        return Inertia::render('requests/index', [
            'records' => $records->through(fn (BloodRequest $item) => $this->row($item)),
            'tab' => $tab,
            'counts' => collect(self::TABS)->except('all')->map(fn (array $statuses) => BloodRequest::query()->whereIn('status', $statuses)->count()),
            'query' => $request->only(['tab', 'search', 'hospital_id', 'urgency', 'source', 'from', 'to', 'sort', 'direction', 'per_page', 'page']),
            'options' => self::options(),
            'can' => ['create' => $request->user()->can('blood-requests.create'), 'export' => $request->user()->can('blood-requests.export')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('blood-requests.create');

        return Inertia::render('requests/form', ['options' => self::options(), 'mode' => 'internal']);
    }

    public function store(BloodRequestFormRequest $request, SubmitBloodRequest $submitter): RedirectResponse
    {
        Gate::authorize('blood-requests.create');
        $bloodRequest = $submitter->handle('internal', $request->requestData(), $request->file('attachments', []), $request->user());

        return to_route('requests.show', $bloodRequest)->with('success', "Permintaan {$bloodRequest->request_number} dicatat.");
    }

    public function show(Request $request, BloodRequest $bloodRequest, StockPicker $picker): Response
    {
        Gate::authorize('blood-requests.view');
        $bloodRequest->load(['hospital', 'items.componentType', 'attachments', 'creator:id,name', 'dispatches.dispatcher:id,name',
            'allocations' => fn ($q) => $q->with(['component:id,component_number,abo,rh,expires_at,status', 'reserver:id,name', 'dispatch:id,dispatch_number', 'hospitalStatusUser:id,name'])->orderBy('id'),
            'events.user:id,name', 'events.allocation.component:id,component_number']);
        $user = $request->user();
        $canAllocate = $user->can('blood-dispatch.create') && $bloodRequest->canAllocate();

        return Inertia::render('requests/show', [
            'request' => self::detail($bloodRequest, full: true),
            'items' => $bloodRequest->items->map(fn (BloodRequestItem $item) => [
                'id' => $item->id,
                'component' => $item->componentType->code.' — '.$item->componentType->name,
                'component_type_id' => $item->component_type_id,
                'blood_group' => $item->bloodGroupLabel(),
                'abo' => $item->abo,
                'rh' => $item->rh,
                'quantity' => $item->quantity,
                'dispatched' => $item->dispatched_quantity,
                'reserved' => $bloodRequest->allocations->where('blood_request_item_id', $item->id)->where('status', 'reserved')->count(),
                'crossmatch_required' => ($item->componentType->attributes['crossmatch_required'] ?? 'yes') !== 'no',
                // Kandidat kantong (urut FEFO/FIFO) hanya dihitung bila boleh mengalokasikan.
                'candidates' => $canAllocate ? $this->candidates($picker, $item) : [],
            ]),
            'allocations' => $bloodRequest->allocations->map(fn (BloodRequestAllocation $allocation) => self::allocationRow($allocation)),
            'dispatches' => $bloodRequest->dispatches->map(fn ($dispatch) => [
                'id' => $dispatch->id,
                'dispatch_number' => $dispatch->dispatch_number,
                'dispatched_at' => $dispatch->dispatched_at->toIso8601String(),
                'received_by_name' => $dispatch->received_by_name,
                'dispatcher' => $dispatch->dispatcher?->name,
                'has_evidence' => $dispatch->evidence_path !== null,
            ]),
            'timeline' => self::timeline($bloodRequest),
            'options' => [
                'priorities' => self::pairs('stock.priorities'),
                'compatibility' => self::pairs('stock.compatibility_results'),
                'hospital_statuses' => self::pairs('stock.hospital_statuses'),
                'policy' => strtoupper($picker->policy()),
            ],
            'can' => [
                'verify' => $user->can('blood-requests.update') && in_array($bloodRequest->status, ['pending_verification', 'submitted'], true),
                'approve' => $user->can('blood-requests.approve') && $bloodRequest->status === 'verified',
                'reject' => $user->can('blood-requests.reject') && in_array($bloodRequest->status, TransitionBloodRequest::ALLOWED_FROM['reject'], true),
                'close' => $user->can('blood-dispatch.create') && in_array($bloodRequest->status, ['approved', 'partially_fulfilled'], true),
                'allocate' => $canAllocate,
                'dispatch' => $canAllocate && $bloodRequest->hospital_id !== null,
                'confirm' => $user->can('usage-confirmations.create'),
                'print' => $user->can('blood-dispatch.print'),
                'setHospital' => $user->can('blood-requests.update') && $bloodRequest->hospital_id === null && $bloodRequest->isOpen(),
                // Pemberitahuan hanya setelah RS mengonfirmasi diterima/digunakan.
                'communicate' => $user->can('recipient-communications.create')
                    && $bloodRequest->allocations->contains(fn (BloodRequestAllocation $allocation) => $allocation->status === 'dispatched' && array_key_exists((string) $allocation->hospital_status, config('messaging.notifiable_hospital_statuses'))),
            ],
            'hospitals' => $bloodRequest->hospital_id === null ? Hospital::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function verify(Request $request, BloodRequest $bloodRequest): RedirectResponse
    {
        Gate::authorize('blood-requests.update');
        $validated = $request->validate([
            'priority' => ['required', Rule::in(array_keys(config('stock.priorities')))],
            'note' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['priority' => 'prioritas']);

        $this->transitions->verify($bloodRequest, $request->user(), $validated['priority'], $validated['note'] ?? null);

        return back()->with('success', 'Permintaan diverifikasi.');
    }

    public function approve(Request $request, BloodRequest $bloodRequest): RedirectResponse
    {
        Gate::authorize('blood-requests.approve');

        if ($bloodRequest->hospital_id === null) {
            return back()->with('error', 'Tetapkan rumah sakit terdaftar sebelum menyetujui.');
        }

        $this->transitions->approve($bloodRequest, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null);

        return back()->with('success', 'Permintaan disetujui. Lanjutkan alokasi kantong.');
    }

    public function reject(Request $request, BloodRequest $bloodRequest): RedirectResponse
    {
        Gate::authorize('blood-requests.reject');
        $this->transitions->reject($bloodRequest, $request->user(), $this->reason($request));

        return back()->with('success', 'Permintaan ditolak.');
    }

    public function close(Request $request, BloodRequest $bloodRequest): RedirectResponse
    {
        Gate::authorize('blood-dispatch.create');
        $this->transitions->close($bloodRequest, $request->user(), $this->reason($request));

        return back()->with('success', 'Permintaan ditutup.');
    }

    /**
     * Permintaan publik dengan RS di luar daftar: petugas menetapkan RS terdaftar.
     */
    public function setHospital(Request $request, BloodRequest $bloodRequest): RedirectResponse
    {
        Gate::authorize('blood-requests.update');
        abort_unless($bloodRequest->hospital_id === null && $bloodRequest->isOpen(), 422);
        $validated = $request->validate(['hospital_id' => ['required', Rule::exists('hospitals', 'id')->where('is_active', true)->whereNull('deleted_at')]]);

        $bloodRequest->forceFill(['hospital_id' => $validated['hospital_id']])->save();
        app(RequestTimeline::class)->record($bloodRequest, 'hospital_set', null, null, "RS ditetapkan: {$bloodRequest->hospital->name} (semula: {$bloodRequest->hospital_name})", $request->user());

        return back()->with('success', 'Rumah sakit ditetapkan.');
    }

    public function attachment(BloodRequestAttachment $attachment): StreamedResponse
    {
        $bloodRequest = BloodRequest::query()->findOrFail($attachment->blood_request_id);
        $user = request()->user();
        abort_unless($user->can('blood-requests.view') || ($user->isHospitalUser() && $user->hospital_id === $bloodRequest->hospital_id && $user->can('hospital-portal.view')), 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name, ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('blood-requests.export');
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'all';
        $query = $this->filtered($request, $tab)->with(['hospital:id,name', 'items.componentType:id,code'])->orderBy('created_at');
        $format = $exporter->resolveFormat($request, 'csv');
        $this->auditLogger->log('blood_requests.exported', metadata: ['format' => $format, 'rows' => (clone $query)->count(), 'filters' => $request->only(['tab', 'search', 'hospital_id', 'urgency', 'source', 'from', 'to'])]);

        if ($format !== 'csv') {
            $rows = $query->get()->map(fn ($item) => [
                $item->request_number, $item->created_at?->format('d/m/Y H:i'), config("stock.request_sources.{$item->source}"), $item->hospitalLabel(),
                config("stock.urgencies.{$item->urgency}"), $item->needed_at?->format('d/m/Y H:i'),
                $item->items->map(fn ($line) => "{$line->componentType->code} {$line->bloodGroupLabel()} ×{$line->quantity} (kirim {$line->dispatched_quantity})")->implode('; '),
                config("stock.request_statuses.{$item->status}"),
            ]);

            return $exporter->stream(
                format: $format,
                filenameBase: 'permintaan-darah',
                title: 'Daftar Permintaan Darah',
                headers: ['No. Permintaan', 'Dibuat', 'Sumber', 'Rumah Sakit', 'Urgensi', 'Dibutuhkan', 'Kebutuhan', 'Status'],
                rows: $rows,
            );
        }

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No. Permintaan', 'Dibuat', 'Sumber', 'Rumah Sakit', 'Urgensi', 'Dibutuhkan', 'Kebutuhan', 'Status'], ';');

            $query->chunk(500, function ($requests) use ($handle): void {
                foreach ($requests as $item) {
                    fputcsv($handle, [
                        $item->request_number, $item->created_at?->format('d/m/Y H:i'), config("stock.request_sources.{$item->source}"), $item->hospitalLabel(),
                        config("stock.urgencies.{$item->urgency}"), $item->needed_at?->format('d/m/Y H:i'),
                        $item->items->map(fn ($line) => "{$line->componentType->code} {$line->bloodGroupLabel()} ×{$line->quantity} (kirim {$line->dispatched_quantity})")->implode('; '),
                        config("stock.request_statuses.{$item->status}"),
                    ], ';');
                }
            });

            fclose($handle);
        }, 'permintaan-darah-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<BloodRequest>
     */
    protected function filtered(Request $request, string $tab): Builder
    {
        $search = strtoupper(trim((string) $request->input('search')));

        return BloodRequest::query()
            ->when(self::TABS[$tab] !== [], fn (Builder $q) => $q->whereIn('status', self::TABS[$tab]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('request_number', 'like', "%{$search}%")->orWhere('requester_name', 'like', "%{$search}%")))
            ->when($request->filled('hospital_id'), fn (Builder $q) => $q->where('hospital_id', $request->integer('hospital_id')))
            ->when($request->filled('urgency'), fn (Builder $q) => $q->where('urgency', $request->input('urgency')))
            ->when($request->filled('source'), fn (Builder $q) => $q->where('source', $request->input('source')))
            ->when($request->date('from'), fn (Builder $q, $from) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $q, $to) => $q->where('created_at', '<=', $to->endOfDay()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function candidates(StockPicker $picker, BloodRequestItem $item): array
    {
        $exact = $item->abo !== null ? $picker->candidates($item->component_type_id, $item->abo, $item->rh, 8) : collect();
        $others = BloodComponent::query()->available()->where('component_type_id', $item->component_type_id)
            ->when($item->abo !== null, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('abo', '!=', $item->abo)->orWhere('rh', '!=', $item->rh)))
            ->orderBy('expires_at')->limit(8)->get();

        return $exact->concat($others)->map(fn (BloodComponent $component) => [
            'id' => $component->id,
            'component_number' => $component->component_number,
            'blood_group' => $component->bloodGroupLabel(),
            'expires_at' => $component->expires_at->toIso8601String(),
            'matches_group' => $item->abo === null || ($component->abo === $item->abo && $component->rh === $item->rh),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(BloodRequest $item): array
    {
        return [
            'id' => $item->id,
            'request_number' => $item->request_number,
            'source' => $item->source,
            'status' => $item->status,
            'status_label' => config("stock.request_statuses.{$item->status}"),
            'hospital' => $item->hospitalLabel(),
            'urgency' => $item->urgency,
            'urgency_label' => config("stock.urgencies.{$item->urgency}"),
            'priority' => $item->priority,
            'patient' => $item->maskedPatientReference(),
            'needed_at' => $item->needed_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
            'summary' => $item->items->map(fn ($line) => "{$line->componentType->code} {$line->bloodGroupLabel()} ×{$line->quantity}")->implode(', '),
            'progress' => ['dispatched' => (int) $item->items->sum('dispatched_quantity'), 'quantity' => (int) $item->items->sum('quantity')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(BloodRequest $item, bool $full): array
    {
        return [
            ...self::row($item->loadMissing('items.componentType')),
            'hospital_id' => $item->hospital_id,
            'hospital_name' => $item->hospital_name,
            'patient_reference' => $full ? $item->patient_reference : $item->maskedPatientReference(),
            'patient_initials' => $item->patient_initials,
            'patient_gender' => $item->patient_gender,
            'patient_blood_group' => $item->patient_abo ? $item->patient_abo.(config("stock.rh.{$item->patient_rh}") ?? '') : null,
            'ward' => $item->ward,
            'indication' => $full ? $item->indication : null,
            'requester_name' => $item->requester_name,
            'requester_relation' => $item->requester_relation,
            'requester_phone' => $full ? $item->requester_phone : $item->requester_phone_masked,
            'notes' => $item->notes,
            'source_label' => config("stock.request_sources.{$item->source}"),
            'priority_label' => $item->priority ? config("stock.priorities.{$item->priority}") : null,
            'closing_reason' => $item->closing_reason,
            'attachments' => $item->attachments->map(fn (BloodRequestAttachment $attachment) => ['id' => $attachment->id, 'name' => $attachment->original_name, 'size' => $attachment->size]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function allocationRow(BloodRequestAllocation $allocation): array
    {
        return [
            'id' => $allocation->id,
            'item_id' => $allocation->blood_request_item_id,
            'component_id' => $allocation->blood_component_id,
            'component_number' => $allocation->component->component_number,
            'blood_group' => $allocation->component->bloodGroupLabel(),
            'expires_at' => $allocation->component->expires_at->toIso8601String(),
            'status' => $allocation->status,
            'compatibility' => config("stock.compatibility_results.{$allocation->compatibility}"),
            'compatibility_method' => $allocation->compatibility_method,
            'group_override_reason' => $allocation->group_override_reason,
            'fefo_override_reason' => $allocation->fefo_override_reason,
            'reserved_by' => $allocation->reserver?->name,
            'reserved_at' => $allocation->reserved_at->toIso8601String(),
            'dispatch_number' => $allocation->dispatch?->dispatch_number,
            'hospital_status' => $allocation->hospital_status,
            'hospital_status_label' => $allocation->hospital_status ? config("stock.hospital_statuses.{$allocation->hospital_status}") : null,
            'hospital_status_at' => $allocation->hospital_status_at?->toIso8601String(),
            'hospital_status_by' => $allocation->hospitalStatusUser?->name,
            'hospital_status_reason' => $allocation->hospital_status_reason,
            'has_hospital_evidence' => $allocation->hospital_evidence_path !== null,
            'return_received_at' => $allocation->return_received_at?->toIso8601String(),
            'cancelled_reason' => $allocation->cancelled_reason,
            'next_statuses' => $allocation->status === 'dispatched' ? config("stock.hospital_transitions.{$allocation->hospital_status}", []) : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function timeline(BloodRequest $bloodRequest): array
    {
        return $bloodRequest->events->map(fn (BloodRequestEvent $event) => [
            'id' => $event->id,
            'event' => $event->event,
            'from' => $event->from_status,
            'to' => $event->to_status,
            'note' => $event->note,
            'user' => $event->user?->name,
            'actor_label' => $event->actor_label,
            'created_at' => $event->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'hospitals' => Hospital::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'components' => ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name']),
            'abo' => config('stock.abo'),
            'rh' => self::pairs('stock.rh'),
            'urgencies' => self::pairs('stock.urgencies'),
            'sources' => self::pairs('stock.request_sources'),
            'statuses' => self::pairs('stock.request_statuses'),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function pairs(string $key): array
    {
        return collect(config($key))->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all();
    }

    protected function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], attributes: ['reason' => 'alasan'])['reason'];
    }
}
