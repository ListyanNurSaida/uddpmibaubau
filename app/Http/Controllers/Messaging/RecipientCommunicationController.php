<?php

namespace App\Http\Controllers\Messaging;

use App\Actions\Messaging\ManageRecipientContact;
use App\Actions\Messaging\QueueRecipientMessage;
use App\Actions\Messaging\ResendRecipientMessage;
use App\Http\Controllers\Controller;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\MessageTemplate;
use App\Models\RecipientContact;
use App\Models\RecipientMessage;
use App\Models\RecipientMessageAttempt;
use App\Services\Messaging\MessageRenderer;
use App\Services\Messaging\ProviderRegistry;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Komunikasi Penerima (PRD 7.6): pemberitahuan kepada pasien/keluarga setelah
 * rumah sakit mengonfirmasi kantong diterima/digunakan.
 */
class RecipientCommunicationController extends Controller
{
    public function __construct(
        protected ProviderRegistry $providers,
        protected MessageRenderer $renderer,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('recipient-communications.view');

        $records = TableQuery::fromRequest($request, sortable: ['queued_at', 'sent_at'], searchable: [], defaultSort: 'queued_at', defaultDirection: 'desc')
            ->apply(RecipientMessage::query()
                ->with(['request:id,request_number', 'contact:id,name,relation', 'template:id,code,name', 'creator:id,name'])
                ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')))
                ->when($request->filled('channel'), fn (Builder $q) => $q->where('channel', $request->input('channel')))
                ->when(filled($request->input('search')), fn (Builder $q) => $q->whereHas('request', fn (Builder $r) => $r->where('request_number', 'like', '%'.strtoupper(trim((string) $request->input('search'))).'%')))
                ->when($request->date('from'), fn (Builder $q, $from) => $q->where('queued_at', '>=', $from->startOfDay()))
                ->when($request->date('to'), fn (Builder $q, $to) => $q->where('queued_at', '<=', $to->endOfDay())));

        return Inertia::render('communications/index', [
            'records' => $records->through(fn (RecipientMessage $message) => $this->row($message)),
            'counts' => RecipientMessage::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total),
            'query' => $request->only(['search', 'status', 'channel', 'from', 'to', 'sort', 'direction', 'per_page', 'page']),
            'options' => ['statuses' => config('messaging.message_statuses'), 'channels' => config('messaging.channels')],
            'resendLimit' => (int) config('messaging.manual_resend_limit'),
            'can' => ['resend' => $request->user()->can('recipient-communications.create')],
        ]);
    }

    public function show(RecipientMessage $message): Response
    {
        Gate::authorize('recipient-communications.view');
        $message->load(['request:id,request_number', 'contact', 'template', 'creator:id,name', 'attemptLogs.user:id,name']);

        return Inertia::render('communications/show', [
            'message' => [
                ...$this->row($message),
                'body' => $message->body,
                'legal_basis' => config("messaging.legal_bases.{$message->contact->legal_basis}"),
                'verification_method' => config("messaging.verification_methods.{$message->contact->verification_method}"),
                'contact_revoked' => ! $message->contact->isActive(),
            ],
            'attempts' => $message->attemptLogs->map(fn (RecipientMessageAttempt $attempt) => [
                ...$attempt->only(['id', 'event', 'driver', 'provider_message_id', 'error']),
                'user' => $attempt->user?->name,
                'created_at' => $attempt->created_at?->toIso8601String(),
            ]),
            'resendLimit' => (int) config('messaging.manual_resend_limit'),
            'can' => ['resend' => request()->user()->can('recipient-communications.create')],
        ]);
    }

    /**
     * Halaman kirim pemberitahuan untuk satu permintaan.
     */
    public function create(Request $request, BloodRequest $bloodRequest): Response
    {
        Gate::authorize('recipient-communications.create');
        $bloodRequest->load(['hospital:id,name', 'allocations' => fn ($q) => $q->where('status', 'dispatched')->with('component:id,component_number')->orderBy('id')]);
        $usable = $this->providers->usableChannels();
        $sample = $this->renderer->variables($bloodRequest, null, collect());

        return Inertia::render('communications/create', [
            'request' => [
                'id' => $bloodRequest->id,
                'request_number' => $bloodRequest->request_number,
                'hospital' => $bloodRequest->hospitalLabel(),
                'requester_name' => $bloodRequest->requester_name,
                'requester_relation' => $bloodRequest->requester_relation,
                'requester_phone_masked' => $bloodRequest->requester_phone_masked,
            ],
            'allocations' => $bloodRequest->allocations->map(fn (BloodRequestAllocation $allocation) => [
                'id' => $allocation->id,
                'component_number' => $allocation->component->component_number,
                'hospital_status' => $allocation->hospital_status,
                'hospital_status_label' => config("stock.hospital_statuses.{$allocation->hospital_status}"),
                'hospital_status_at' => $allocation->hospital_status_at?->toIso8601String(),
                'notifiable' => array_key_exists((string) $allocation->hospital_status, config('messaging.notifiable_hospital_statuses')),
            ]),
            'contacts' => RecipientContact::query()->where('blood_request_id', $bloodRequest->id)->with('verifier:id,name')->orderBy('id')->get()
                ->map(fn (RecipientContact $contact) => [
                    ...$contact->only(['id', 'name', 'relation', 'phone_masked', 'legal_basis_note', 'revoked_reason']),
                    'legal_basis' => config("messaging.legal_bases.{$contact->legal_basis}"),
                    'verification_method' => config("messaging.verification_methods.{$contact->verification_method}"),
                    'verified_by' => $contact->verifier?->name,
                    'verified_at' => $contact->verified_at->toIso8601String(),
                    'active' => $contact->isActive(),
                ]),
            'templates' => MessageTemplate::query()->approved()->orderBy('name')->get(['id', 'code', 'version', 'name', 'channel', 'body']),
            'channels' => collect(config('messaging.channels'))->map(fn (string $label, string $code) => [
                'value' => $code,
                'label' => $label,
                'available' => $usable->has($code),
                'simulation' => (bool) $usable->get($code)?->driverClass()::isSimulation(),
            ])->values(),
            'messages' => RecipientMessage::query()->where('blood_request_id', $bloodRequest->id)->with(['contact:id,name,relation', 'template:id,code,name', 'creator:id,name'])->latest('id')->get()
                ->map(fn (RecipientMessage $message) => $this->row($message)),
            'variables' => [
                'rumah_sakit' => $sample['rumah_sakit'],
                'nomor_permintaan' => $sample['nomor_permintaan'],
                'nama_udd' => $sample['nama_udd'],
                'telepon_udd' => $sample['telepon_udd'],
            ],
            'usageLabels' => config('messaging.notifiable_hospital_statuses'),
            'options' => ['legal_bases' => config('messaging.legal_bases'), 'verification_methods' => config('messaging.verification_methods')],
            'smsMaxSegments' => (int) config('messaging.sms_max_segments'),
        ]);
    }

    public function store(Request $request, BloodRequest $bloodRequest, QueueRecipientMessage $queue): RedirectResponse
    {
        Gate::authorize('recipient-communications.create');
        $validated = $request->validate([
            'recipient_contact_id' => ['required', 'integer'],
            'message_template_id' => ['required', 'integer'],
            'channel' => ['required', Rule::in(array_keys(config('messaging.channels')))],
            'allocation_ids' => ['required', 'array', 'min:1'],
            'allocation_ids.*' => ['integer'],
            'reviewed' => ['accepted'],
        ], ['reviewed.accepted' => 'Tinjau isi pesan dan centang konfirmasi sebelum mengirim.'], ['recipient_contact_id' => 'kontak', 'message_template_id' => 'template', 'channel' => 'kanal']);

        $contact = RecipientContact::query()->findOrFail($validated['recipient_contact_id']);
        $template = MessageTemplate::query()->findOrFail($validated['message_template_id']);
        $queue->handle($bloodRequest, $contact, $template, $validated['channel'], array_map('intval', $validated['allocation_ids']), $request->user());

        return back()->with('success', 'Pesan masuk antrean pengiriman.');
    }

    public function resend(Request $request, RecipientMessage $message, ResendRecipientMessage $resend): RedirectResponse
    {
        Gate::authorize('recipient-communications.create');
        $resend->handle($message, $request->user());

        return back()->with('success', 'Pesan dimasukkan kembali ke antrean.');
    }

    public function storeContact(Request $request, BloodRequest $bloodRequest, ManageRecipientContact $contacts): RedirectResponse
    {
        Gate::authorize('recipient-communications.create');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:30'],
            'legal_basis' => ['required', Rule::in(array_keys(config('messaging.legal_bases')))],
            'legal_basis_note' => ['nullable', 'string', 'max:500'],
            'verification_method' => ['required', Rule::in(array_keys(config('messaging.verification_methods')))],
            'verified' => ['accepted'],
        ], ['verified.accepted' => 'Centang pernyataan bahwa kontak telah diverifikasi.'], [
            'name' => 'nama', 'relation' => 'hubungan', 'phone' => 'nomor telepon', 'legal_basis' => 'dasar komunikasi', 'verification_method' => 'cara verifikasi',
        ]);

        $contacts->register($bloodRequest, collect($validated)->except('verified')->all(), $request->user());

        return back()->with('success', 'Kontak terverifikasi ditambahkan.');
    }

    public function revokeContact(Request $request, RecipientContact $contact, ManageRecipientContact $contacts): RedirectResponse
    {
        Gate::authorize('recipient-communications.create');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
        $contacts->revoke($contact, $reason, $request->user());

        return back()->with('success', 'Kontak dinonaktifkan; tidak akan dikirimi pesan.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(RecipientMessage $message): array
    {
        return [
            'id' => $message->id,
            'request_id' => $message->blood_request_id,
            'request_number' => $message->request?->request_number,
            'contact' => $message->contact ? "{$message->contact->name} ({$message->contact->relation})" : null,
            'to_masked' => $message->to_masked,
            'channel' => $message->channel,
            'channel_label' => config("messaging.channels.{$message->channel}"),
            'driver' => $message->driver,
            'simulation' => (bool) (($class = config("messaging.drivers.{$message->driver}")) && $class::isSimulation()),
            'template' => $message->template ? "{$message->template->code} v{$message->template_version}" : null,
            'usage_status' => config("messaging.notifiable_hospital_statuses.{$message->usage_status}"),
            'status' => $message->status,
            'status_label' => config("messaging.message_statuses.{$message->status}"),
            'provider_message_id' => $message->provider_message_id,
            'attempts' => $message->attempts,
            'manual_resends' => $message->manual_resends,
            'last_error' => $message->last_error,
            'queued_at' => $message->queued_at->toIso8601String(),
            'sent_at' => $message->sent_at?->toIso8601String(),
            'failed_at' => $message->failed_at?->toIso8601String(),
            'creator' => $message->creator?->name,
        ];
    }
}
