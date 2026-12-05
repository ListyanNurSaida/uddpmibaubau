<?php

namespace App\Http\Controllers\Letters;

use App\Actions\Letters\IncomingLetterWorkflow;
use App\Http\Controllers\Controller;
use App\Models\IncomingLetter;
use App\Models\LetterDisposition;
use App\Models\LetterEvent;
use App\Models\LetterFile;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\LetterTimeline;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingLetterController extends Controller
{
    public const TABS = [
        'active' => ['registered', 'awaiting_disposition', 'disposed', 'in_progress'],
        'completed' => ['completed'],
        'archived' => ['archived'],
        'all' => [],
    ];

    public function __construct(protected IncomingLetterWorkflow $workflow) {}

    public function index(Request $request): Response
    {
        Gate::authorize('incoming-letters.view');
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'active';

        $records = TableQuery::fromRequest($request, sortable: ['received_at', 'agenda_number'], searchable: [], defaultSort: 'received_at', defaultDirection: 'desc')
            ->apply($this->filtered($request, $tab)->with(['category:id,code,name', 'dispositions:id,incoming_letter_id,status,due_date']));

        return Inertia::render('letters/incoming/index', [
            'records' => $records->through(fn (IncomingLetter $letter) => self::row($letter)),
            'tab' => $tab,
            'query' => $request->only(['tab', 'search', 'category_id', 'urgency', 'from', 'to', 'sort', 'direction', 'per_page', 'page']),
            'options' => self::options(),
            'can' => ['create' => $request->user()->can('incoming-letters.create'), 'export' => $request->user()->can('incoming-letters.export'), 'print' => $request->user()->can('incoming-letters.print')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('incoming-letters.create');

        return Inertia::render('letters/incoming/form', ['letter' => null, 'options' => self::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('incoming-letters.create');
        $request->validate(['files' => ['array', 'max:10'], 'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], attributes: ['files.*' => 'pindaian surat']);
        $letter = $this->workflow->register($this->validated($request), $request->file('files', []), $request->user());

        return to_route('letters.incoming.show', $letter)->with('success', "Surat diregistrasi dengan nomor agenda {$letter->agenda_number}.");
    }

    public function show(Request $request, IncomingLetter $letter): Response
    {
        $this->authorizeView($request, $letter);
        $user = $request->user();
        $letter->load(['category', 'receiver:id,name', 'files.user:id,name', 'events.user:id,name', 'dispositions' => fn ($q) => $q->with(['from:id,name', 'to:id,name'])]);
        $myDisposition = $letter->dispositions->firstWhere('to_user_id', $user->id);

        if ($myDisposition && $myDisposition->read_at === null) {
            $myDisposition->forceFill(['read_at' => now()])->save();
        }

        $open = ! in_array($letter->status, ['completed', 'archived'], true);

        return Inertia::render('letters/incoming/show', [
            'letter' => [
                ...self::row($letter),
                'original_date' => $letter->original_date?->toDateString(),
                'summary' => $letter->summary,
                'channel_label' => config("letters.channels.{$letter->channel}"),
                'received_by' => $letter->receiver?->name,
                'closing_note' => $letter->closing_note,
                'category_id' => $letter->category_id,
                'channel' => $letter->channel,
            ],
            'files' => $letter->files->map(fn (LetterFile $file) => self::file($file)),
            'dispositions' => $letter->dispositions->map(fn (LetterDisposition $disposition) => self::disposition($disposition)),
            'timeline' => $letter->events->map(fn (LetterEvent $event) => self::event($event)),
            'myDispositionId' => $myDisposition?->id,
            'staff' => $user->can('letter-dispositions.create') || $myDisposition ? self::staff() : [],
            'can' => [
                'update' => $user->can('incoming-letters.update') && $open,
                'submit' => $user->can('incoming-letters.update') && $letter->status === 'registered',
                'dispose' => $user->can('letter-dispositions.create') && $open,
                'close' => $user->can('incoming-letters.update') && $open,
                'archive' => $user->can('incoming-letters.update') && $letter->status === 'completed',
                'upload' => $user->can('incoming-letters.update') && $letter->status !== 'archived',
            ],
            'options' => ['priorities' => config('letters.urgencies'), 'dispositionStatuses' => config('letters.disposition_statuses')],
        ]);
    }

    public function edit(IncomingLetter $letter): Response
    {
        Gate::authorize('incoming-letters.update');

        return Inertia::render('letters/incoming/form', [
            'letter' => [
                ...$letter->only(['id', 'agenda_number', 'original_number', 'sender', 'subject', 'category_id', 'urgency', 'confidentiality', 'channel', 'summary']),
                'received_at' => $letter->received_at->format('Y-m-d\TH:i'),
                'original_date' => $letter->original_date?->toDateString(),
            ],
            'options' => self::options(),
        ]);
    }

    public function update(Request $request, IncomingLetter $letter): RedirectResponse
    {
        Gate::authorize('incoming-letters.update');
        $this->workflow->update($letter, $this->validated($request), $request->user());

        return to_route('letters.incoming.show', $letter)->with('success', 'Data surat diperbarui.');
    }

    public function submit(Request $request, IncomingLetter $letter): RedirectResponse
    {
        Gate::authorize('incoming-letters.update');
        $this->workflow->submitForDisposition($letter, $request->user(), $request->input('note'));

        return back()->with('success', 'Surat diajukan untuk disposisi.');
    }

    public function dispose(Request $request, IncomingLetter $letter): RedirectResponse
    {
        $parent = $request->filled('parent_id') ? LetterDisposition::query()->where('incoming_letter_id', $letter->id)->findOrFail($request->integer('parent_id')) : null;
        abort_unless($request->user()->can('letter-dispositions.create') || ($parent && $parent->to_user_id === $request->user()->id), 403);

        $validated = $request->validate([
            'recipient_ids' => ['required', 'array', 'min:1', 'max:20'],
            'recipient_ids.*' => ['integer'],
            'instruction' => ['required', 'string', 'max:1000'],
            'priority' => ['required', Rule::in(array_keys(config('letters.urgencies')))],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
        ], attributes: ['recipient_ids' => 'penerima', 'instruction' => 'instruksi', 'due_date' => 'tenggat']);

        $this->workflow->dispose($letter, array_map('intval', $validated['recipient_ids']), $validated['instruction'], $validated['priority'], $validated['due_date'] ?? null, $request->user(), $parent);

        return back()->with('success', 'Disposisi dikirim.');
    }

    public function close(Request $request, IncomingLetter $letter): RedirectResponse
    {
        Gate::authorize('incoming-letters.update');
        $note = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], attributes: ['reason' => 'catatan penyelesaian'])['reason'];
        $this->workflow->close($letter, $note, $request->user());

        return back()->with('success', 'Surat ditandai selesai.');
    }

    public function archive(Request $request, IncomingLetter $letter): RedirectResponse
    {
        Gate::authorize('incoming-letters.update');
        $this->workflow->archive($letter, $request->user());

        return back()->with('success', 'Surat diarsipkan.');
    }

    public function upload(Request $request, IncomingLetter $letter, LetterTimeline $timeline): RedirectResponse
    {
        Gate::authorize('incoming-letters.update');
        abort_if($letter->status === 'archived', 422);
        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], attributes: ['file' => 'berkas']);
        $timeline->storeFile($letter, $request->file('file'), 'scan', $request->user());
        $timeline->record($letter, 'file_uploaded', $request->file('file')->getClientOriginalName(), $request->user());

        return back()->with('success', 'Berkas ditambahkan.');
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('incoming-letters.export');
        $tab = array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'all';
        $query = $this->filtered($request, $tab)->with('category:id,name')->orderBy('received_at');
        $auditLogger->log('incoming_letters.exported', metadata: ['rows' => (clone $query)->count(), 'filters' => $request->only(['tab', 'search', 'category_id', 'from', 'to'])]);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No. Agenda', 'Diterima', 'No. Surat Asli', 'Tgl Surat', 'Pengirim', 'Perihal', 'Jenis', 'Urgensi', 'Sifat', 'Status'], ';');
            $query->chunk(500, function ($letters) use ($handle): void {
                foreach ($letters as $letter) {
                    fputcsv($handle, [
                        $letter->agenda_number, $letter->received_at->format('d/m/Y H:i'), $letter->original_number, $letter->original_date?->format('d/m/Y'),
                        $letter->sender, $letter->subject, $letter->category?->name, config("letters.urgencies.{$letter->urgency}"),
                        config("letters.confidentiality.{$letter->confidentiality}"), config("letters.incoming_statuses.{$letter->status}"),
                    ], ';');
                }
            });
            fclose($handle);
        }, 'register-surat-masuk-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<IncomingLetter>
     */
    protected function filtered(Request $request, string $tab): Builder
    {
        $search = trim((string) $request->input('search'));

        return IncomingLetter::query()->visibleTo($request->user())
            ->when(self::TABS[$tab] !== [], fn (Builder $q) => $q->whereIn('status', self::TABS[$tab]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('agenda_number', 'like', "%{$search}%")
                ->orWhere('original_number', 'like', "%{$search}%")->orWhere('sender', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('urgency'), fn (Builder $q) => $q->where('urgency', $request->input('urgency')))
            ->when($request->date('from'), fn (Builder $q, $from) => $q->where('received_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $q, $to) => $q->where('received_at', '<=', $to->endOfDay()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'received_at' => ['required', 'date', 'before_or_equal:now'],
            'original_number' => ['nullable', 'string', 'max:120'],
            'original_date' => ['nullable', 'date', 'before_or_equal:today'],
            'sender' => ['required', 'string', 'max:200'],
            'subject' => ['required', 'string', 'max:300'],
            'category_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'letter-categories')->whereNull('deleted_at')],
            'urgency' => ['required', Rule::in(array_keys(config('letters.urgencies')))],
            'confidentiality' => ['required', Rule::in(array_keys(config('letters.confidentiality')))],
            'channel' => ['required', Rule::in(array_keys(config('letters.channels')))],
            'summary' => ['nullable', 'string', 'max:3000'],
        ], attributes: ['received_at' => 'tanggal terima', 'original_number' => 'nomor surat asli', 'sender' => 'pengirim', 'subject' => 'perihal', 'category_id' => 'jenis surat']);
    }

    protected function authorizeView(Request $request, IncomingLetter $letter): void
    {
        abort_unless(IncomingLetter::query()->visibleTo($request->user())->whereKey($letter->id)->exists(), 404);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(IncomingLetter $letter): array
    {
        $open = $letter->relationLoaded('dispositions') ? $letter->dispositions->where('status', '!=', 'done') : collect();

        return [
            'id' => $letter->id,
            'agenda_number' => $letter->agenda_number,
            'received_at' => $letter->received_at->toIso8601String(),
            'original_number' => $letter->original_number,
            'sender' => $letter->sender,
            'subject' => $letter->subject,
            'category' => $letter->category?->name,
            'urgency' => $letter->urgency,
            'urgency_label' => config("letters.urgencies.{$letter->urgency}"),
            'confidentiality' => $letter->confidentiality,
            'confidentiality_label' => config("letters.confidentiality.{$letter->confidentiality}"),
            'status' => $letter->status,
            'status_label' => config("letters.incoming_statuses.{$letter->status}"),
            'open_dispositions' => $open->count(),
            'overdue' => $open->contains(fn ($d) => $d->due_date && $d->due_date->lt(today())),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function disposition(LetterDisposition $disposition): array
    {
        return [
            'id' => $disposition->id,
            'parent_id' => $disposition->parent_id,
            'from' => $disposition->from?->name,
            'to' => $disposition->to?->name,
            'to_user_id' => $disposition->to_user_id,
            'instruction' => $disposition->instruction,
            'priority' => $disposition->priority,
            'priority_label' => config("letters.urgencies.{$disposition->priority}"),
            'due_date' => $disposition->due_date?->toDateString(),
            'overdue' => $disposition->isOverdue(),
            'status' => $disposition->status,
            'status_label' => config("letters.disposition_statuses.{$disposition->status}"),
            'response' => $disposition->response,
            'read_at' => $disposition->read_at?->toIso8601String(),
            'responded_at' => $disposition->responded_at?->toIso8601String(),
            'created_at' => $disposition->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function file(LetterFile $file): array
    {
        return [
            'id' => $file->id, 'kind' => $file->kind, 'name' => $file->original_name, 'size' => $file->size,
            'uploaded_by' => $file->user?->name, 'created_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(LetterEvent $event): array
    {
        return ['id' => $event->id, 'event' => $event->event, 'note' => $event->note, 'user' => $event->user?->name, 'created_at' => $event->created_at?->toIso8601String()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'categories' => ReferenceItem::query()->ofType('letter-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes'])
                ->map(fn (ReferenceItem $item) => ['id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'restricted' => ($item->attributes['restricted'] ?? 'no') === 'yes']),
            'urgencies' => config('letters.urgencies'),
            'confidentiality' => config('letters.confidentiality'),
            'channels' => config('letters.channels'),
            'statuses' => config('letters.incoming_statuses'),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function staff(): array
    {
        return User::query()->where('is_active', true)->whereNull('hospital_id')->orderBy('name')->get(['id', 'name'])->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all();
    }
}
