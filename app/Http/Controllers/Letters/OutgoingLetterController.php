<?php

namespace App\Http\Controllers\Letters;

use App\Actions\Letters\OutgoingLetterWorkflow;
use App\Http\Controllers\Controller;
use App\Models\LetterEvent;
use App\Models\LetterFile;
use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterReview;
use App\Models\OutgoingLetterVersion;
use App\Models\ReferenceItem;
use App\Models\Signatory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\LetterNumberService;
use App\Services\Letters\LetterTimeline;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutgoingLetterController extends Controller
{
    public const TABS = [
        'draft' => ['draft'],
        'review' => ['in_review'],
        'issued' => ['issued', 'sent'],
        'archived' => ['archived', 'cancelled'],
        'all' => [],
    ];

    public function __construct(protected OutgoingLetterWorkflow $workflow) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('outgoing-letters.view') || $request->user()->can('outgoing-letters.create'), 403);
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'draft';

        $records = TableQuery::fromRequest($request, sortable: ['updated_at', 'letter_date', 'number'], searchable: [], defaultSort: 'updated_at', defaultDirection: 'desc')
            ->apply($this->filtered($request, $tab)->with(['category:id,code,name', 'creator:id,name']));

        return Inertia::render('letters/outgoing/index', [
            'records' => $records->through(fn (OutgoingLetter $letter) => self::row($letter)),
            'tab' => $tab,
            'counts' => ['review' => OutgoingLetter::query()->visibleTo($request->user())->where('status', 'in_review')->count()],
            'query' => $request->only(['tab', 'search', 'category_id', 'from', 'to', 'sort', 'direction', 'per_page', 'page']),
            'options' => self::options(),
            'can' => [
                'create' => $request->user()->can('outgoing-letters.create'),
                'export' => $request->user()->can('outgoing-letters.export'),
            ],
        ]);
    }

    public function create(Request $request, LetterNumberService $numbers): Response
    {
        Gate::authorize('outgoing-letters.create');

        return Inertia::render('letters/outgoing/form', ['letter' => null, 'options' => self::options(), 'previews' => $this->previews($numbers)]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('outgoing-letters.create');
        $letter = $this->workflow->saveDraft(null, $this->validated($request), $request->user());

        return to_route('letters.outgoing.show', $letter)->with('success', 'Draf surat disimpan.');
    }

    public function show(Request $request, OutgoingLetter $letter, LetterNumberService $numbers): Response
    {
        $this->authorizeView($request, $letter);
        $user = $request->user();
        $letter->load(['category', 'signatory', 'creator:id,name', 'issuer:id,name', 'parent:id,number,subject', 'revisions:id,parent_id,number,status',
            'versions.user:id,name', 'reviews.user:id,name', 'files.user:id,name', 'events.user:id,name']);
        $owner = $letter->created_by === $user->id;
        $canManage = $user->can('outgoing-letters.update');

        return Inertia::render('letters/outgoing/show', [
            'letter' => [
                ...self::row($letter),
                ...$letter->only(['recipient_address', 'basis', 'body', 'attachment_note', 'carbon_copy', 'version', 'content_hash', 'sent_method', 'sent_note', 'cancel_reason']),
                'signatory_id' => $letter->signatory_id,
                'signatory' => $letter->signatory ? "{$letter->signatory->name} — {$letter->signatory->position_title}" : null,
                'signature_url' => $letter->signature_path ? route('letters.outgoing.signature', $letter) : null,
                'signature_size' => $letter->signature_size ?? 'medium',
                'issued_by' => $letter->issuer?->name,
                'issued_at' => $letter->issued_at?->toIso8601String(),
                'sent_at' => $letter->sent_at?->toIso8601String(),
                'sent_method_label' => $letter->sent_method ? config("letters.send_methods.{$letter->sent_method}") : null,
                'parent' => $letter->parent?->only(['id', 'number', 'subject']),
                'revisions' => $letter->revisions->map->only(['id', 'number', 'status']),
                'number_preview' => $letter->number === null ? $numbers->previewOutgoing($letter->category) : null,
            ],
            'versions' => $letter->versions->map(fn (OutgoingLetterVersion $version) => ['version' => $version->version, 'note' => $version->note, 'user' => $version->user?->name, 'created_at' => $version->created_at?->toIso8601String()]),
            'reviews' => $letter->reviews->map(fn (OutgoingLetterReview $review) => ['id' => $review->id, 'decision' => $review->decision, 'note' => $review->note, 'version' => $review->version, 'user' => $review->user?->name, 'created_at' => $review->created_at?->toIso8601String()]),
            'files' => $letter->files->map(fn (LetterFile $file) => IncomingLetterController::file($file)),
            'timeline' => $letter->events->map(fn (LetterEvent $event) => IncomingLetterController::event($event)),
            'options' => [
                'send_methods' => config('letters.send_methods'),
                'signatories' => self::signatoriesForUser($user),
            ],
            'can' => [
                'edit' => $letter->isEditable() && ($owner || $canManage),
                'submit' => $letter->status === 'draft' && ($owner || $canManage),
                'approve' => $letter->status === 'in_review' && $user->can('outgoing-letters.approve') && ($user->isSuperAdmin() || ! $owner),
                'send' => $letter->status === 'issued' && $canManage,
                'archive' => in_array($letter->status, ['issued', 'sent'], true) && $canManage,
                'cancel' => in_array($letter->status, ['draft', 'in_review'], true) ? ($owner || $canManage) : (in_array($letter->status, ['issued', 'sent'], true) && $user->can('outgoing-letters.void')),
                'revise' => in_array($letter->status, ['issued', 'sent', 'archived'], true) && $user->can('outgoing-letters.create'),
                'print' => $letter->number !== null ? $user->can('outgoing-letters.print') : ($owner || $canManage),
                'upload' => $letter->status !== 'cancelled' && ($owner || $canManage),
            ],
        ]);
    }

    public function edit(Request $request, OutgoingLetter $letter, LetterNumberService $numbers): Response
    {
        $this->authorizeEdit($request, $letter);

        return Inertia::render('letters/outgoing/form', [
            'letter' => $letter->only(['id', ...OutgoingLetter::CONTENT_FIELDS, 'version']),
            'options' => self::options(),
            'previews' => $this->previews($numbers),
        ]);
    }

    public function update(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        $this->authorizeEdit($request, $letter);
        $this->workflow->saveDraft($letter, $this->validated($request), $request->user());

        return to_route('letters.outgoing.show', $letter)->with('success', 'Draf diperbarui (versi baru tersimpan).');
    }

    public function submit(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        $this->authorizeEdit($request, $letter);
        $this->workflow->submit($letter, $request->user());

        return back()->with('success', 'Draf diajukan untuk persetujuan.');
    }

    public function approve(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        Gate::authorize('outgoing-letters.approve');
        $this->authorizeView($request, $letter);
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'signatory_id' => ['nullable', Rule::exists('signatories', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'signature_data' => ['nullable', 'string', 'max:1500000'],
            'use_saved_signature' => ['nullable', 'boolean'],
            'signature_size' => ['nullable', Rule::in(['small', 'medium', 'large'])],
        ], attributes: ['note' => 'catatan', 'signatory_id' => 'penandatangan', 'signature_data' => 'tanda tangan digital']);

        $issued = $this->workflow->approve($letter, $request->user(), $validated['note'] ?? null, $validated);

        return back()->with('success', "Surat disetujui dan terbit dengan nomor {$issued->number}.");
    }

    public function returnForRevision(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        Gate::authorize('outgoing-letters.approve');
        $this->authorizeView($request, $letter);
        $this->workflow->returnForRevision($letter, $request->user(), $this->reason($request));

        return back()->with('success', 'Draf dikembalikan ke pembuat dengan catatan.');
    }

    public function send(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        Gate::authorize('outgoing-letters.update');
        $validated = $request->validate([
            'method' => ['required', Rule::in(array_keys(config('letters.send_methods')))],
            'note' => ['nullable', 'string', 'max:500'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], attributes: ['method' => 'metode pengiriman', 'evidence' => 'bukti kirim']);
        $this->workflow->recordSending($letter, $validated['method'], $validated['note'] ?? null, $request->file('evidence'), $request->user());

        return back()->with('success', 'Pengiriman dicatat.');
    }

    public function archive(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        Gate::authorize('outgoing-letters.update');
        $this->workflow->archive($letter, $request->user());

        return back()->with('success', 'Surat diarsipkan.');
    }

    public function cancel(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        $this->authorizeView($request, $letter);
        $owner = $letter->created_by === $request->user()->id;
        $allowed = in_array($letter->status, ['draft', 'in_review'], true)
            ? $owner || $request->user()->can('outgoing-letters.update')
            : $request->user()->can('outgoing-letters.void');
        abort_unless($allowed, 403);
        $this->workflow->cancel($letter, $this->reason($request), $request->user());

        return back()->with('success', $letter->number ? "Surat {$letter->number} dibatalkan; nomornya tidak akan dipakai ulang." : 'Draf dibatalkan.');
    }

    public function revise(Request $request, OutgoingLetter $letter): RedirectResponse
    {
        Gate::authorize('outgoing-letters.create');
        $this->authorizeView($request, $letter);
        $revision = $this->workflow->revise($letter, $request->user());

        return to_route('letters.outgoing.edit', $revision)->with('success', 'Draf ralat dibuat. Surat asli tetap tersimpan tanpa perubahan.');
    }

    public function print(Request $request, OutgoingLetter $letter): Response
    {
        $this->authorizeView($request, $letter);
        abort_unless($letter->number !== null ? $request->user()->can('outgoing-letters.print') : ($letter->created_by === $request->user()->id || $request->user()->can('outgoing-letters.update')), 403);
        $letter->load(['category', 'signatory']);
        $content = $letter->final_snapshot ?? $letter->contentSnapshot();

        if ($letter->number !== null) {
            app(AuditLogger::class)->log('outgoing_letters.printed', $letter);
        }

        return Inertia::render('letters/outgoing/print', [
            'letter' => [
                'id' => $letter->id,
                'number' => $letter->number,
                'status' => $letter->status,
                'draft' => $letter->number === null,
                'cancelled' => $letter->status === 'cancelled',
                'letter_date' => $letter->letter_date?->toDateString(),
                'content' => $content,
                'signature_url' => $letter->signature_path ? route('letters.outgoing.signature', $letter) : null,
                'signature_size' => $letter->signature_size ?? 'medium',
                'confidentiality_label' => config('letters.confidentiality.'.($content['confidentiality'] ?? 'normal')),
                'parent_number' => $letter->parent?->number,
            ],
            'udd' => [
                'name' => config('udd.name'), 'address' => config('udd.address'), 'city' => config('udd.city'), 'province' => config('udd.province'),
                'phone' => config('udd.phone'), 'email' => config('udd.email'), 'website' => config('udd.website_url'),
                'logo_url' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
                'letterhead_url' => config('udd.letterhead_path') ? asset(config('udd.letterhead_path')) : null,
            ],
        ]);
    }

    public function upload(Request $request, OutgoingLetter $letter, LetterTimeline $timeline): RedirectResponse
    {
        $this->authorizeView($request, $letter);
        abort_unless($letter->status !== 'cancelled' && ($letter->created_by === $request->user()->id || $request->user()->can('outgoing-letters.update')), 403);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,docx', 'max:10240'],
            'kind' => ['required', Rule::in(['attachment', 'signed'])],
        ], attributes: ['file' => 'berkas']);
        abort_if($validated['kind'] === 'signed' && $letter->number === null, 422, 'Pindaian bertanda tangan hanya untuk surat yang sudah terbit.');

        $timeline->storeFile($letter, $request->file('file'), $validated['kind'], $request->user());
        $timeline->record($letter, 'file_uploaded', ($validated['kind'] === 'signed' ? 'Pindaian bertanda tangan: ' : 'Lampiran: ').$request->file('file')->getClientOriginalName(), $request->user());

        return back()->with('success', 'Berkas ditambahkan (berkas sebelumnya tetap tersimpan).');
    }

    public function signature(Request $request, OutgoingLetter $letter): StreamedResponse
    {
        $this->authorizeView($request, $letter);
        abort_unless($letter->signature_path && Storage::disk('local')->exists($letter->signature_path), 404);

        return Storage::disk('local')->response($letter->signature_path, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('outgoing-letters.export');
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'all';
        $query = $this->filtered($request, $tab)->with('category:id,name', 'signatory:id,name')->orderByRaw('letter_date is null')->orderBy('letter_date')->orderBy('id');
        $auditLogger->log('outgoing_letters.exported', metadata: ['rows' => (clone $query)->count(), 'filters' => $request->only(['tab', 'search', 'category_id', 'from', 'to'])]);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Nomor', 'Tanggal', 'Jenis', 'Perihal', 'Kepada', 'Penandatangan', 'Sifat', 'Status', 'Dikirim', 'Metode'], ';');
            $query->chunk(500, function ($letters) use ($handle): void {
                foreach ($letters as $letter) {
                    fputcsv($handle, [
                        $letter->number ?? '(belum terbit)', $letter->letter_date?->format('d/m/Y'), $letter->category?->name, $letter->subject, $letter->recipient,
                        $letter->signatory?->name, config("letters.confidentiality.{$letter->confidentiality}"), config("letters.outgoing_statuses.{$letter->status}"),
                        $letter->sent_at?->format('d/m/Y H:i'), $letter->sent_method ? config("letters.send_methods.{$letter->sent_method}") : null,
                    ], ';');
                }
            });
            fclose($handle);
        }, 'register-surat-keluar-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<OutgoingLetter>
     */
    protected function filtered(Request $request, string $tab): Builder
    {
        $search = trim((string) $request->input('search'));

        return OutgoingLetter::query()->visibleTo($request->user())
            ->when(self::TABS[$tab] !== [], fn (Builder $q) => $q->whereIn('status', self::TABS[$tab]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('number', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%")->orWhere('recipient', 'like', "%{$search}%")))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->date('from'), fn (Builder $q, $from) => $q->whereDate('letter_date', '>=', $from))
            ->when($request->date('to'), fn (Builder $q, $to) => $q->whereDate('letter_date', '<=', $to));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'category_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'letter-categories')->where('is_active', true)->whereNull('deleted_at')],
            'subject' => ['required', 'string', 'max:300'],
            'recipient' => ['required', 'string', 'max:300'],
            'recipient_address' => ['nullable', 'string', 'max:1000'],
            'basis' => ['nullable', 'string', 'max:3000'],
            'body' => ['required', 'string', 'max:20000'],
            'attachment_note' => ['nullable', 'string', 'max:120'],
            'carbon_copy' => ['nullable', 'string', 'max:1000'],
            'confidentiality' => ['required', Rule::in(array_keys(config('letters.confidentiality')))],
            'signatory_id' => ['nullable', Rule::exists('signatories', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ], attributes: ['category_id' => 'jenis surat', 'subject' => 'perihal', 'recipient' => 'kepada', 'body' => 'isi surat', 'signatory_id' => 'penandatangan']);
    }

    /**
     * @return array<int, string>
     */
    protected function previews(LetterNumberService $numbers): array
    {
        return ReferenceItem::query()->ofType('letter-categories')->active()->get()->mapWithKeys(fn (ReferenceItem $item) => [$item->id => $numbers->previewOutgoing($item)])->all();
    }

    protected function authorizeView(Request $request, OutgoingLetter $letter): void
    {
        abort_unless(OutgoingLetter::query()->visibleTo($request->user())->whereKey($letter->id)->exists(), 404);
    }

    protected function authorizeEdit(Request $request, OutgoingLetter $letter): void
    {
        $this->authorizeView($request, $letter);
        abort_unless($letter->created_by === $request->user()->id || $request->user()->can('outgoing-letters.update'), 403);
    }

    protected function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan/catatan'])['reason'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(OutgoingLetter $letter): array
    {
        return [
            'id' => $letter->id,
            'number' => $letter->number,
            'letter_date' => $letter->letter_date?->toDateString(),
            'subject' => $letter->subject,
            'recipient' => $letter->recipient,
            'category' => $letter->category?->name,
            'category_id' => $letter->category_id,
            'confidentiality' => $letter->confidentiality,
            'confidentiality_label' => config("letters.confidentiality.{$letter->confidentiality}"),
            'status' => $letter->status,
            'status_label' => config("letters.outgoing_statuses.{$letter->status}"),
            'creator' => $letter->creator?->name,
            'is_revision' => $letter->parent_id !== null,
            'updated_at' => $letter->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            ...IncomingLetterController::options(),
            'signatories' => Signatory::query()->where('is_active', true)->orderBy('name')->get()
                ->filter(fn (Signatory $signatory) => in_array('letter', (array) $signatory->document_types, true))
                ->map(fn (Signatory $signatory) => ['id' => $signatory->id, 'name' => "{$signatory->name} — {$signatory->position_title}"])->values(),
            'statuses' => config('letters.outgoing_statuses'),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function signatoriesForUser(User $user): Collection
    {
        $canViewSignatoryFile = $user->can('signatories.view');

        return Signatory::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Signatory $signatory) => in_array('letter', (array) $signatory->document_types, true))
            ->map(fn (Signatory $signatory) => [
                'id' => $signatory->id,
                'name' => "{$signatory->name} — {$signatory->position_title}",
                'has_saved_signature' => $signatory->signature_path !== null,
                'saved_signature_url' => $canViewSignatoryFile && $signatory->signature_path
                    ? route('settings.signatories.file', [$signatory, 'signature'])
                    : null,
            ])
            ->values();
    }
}
