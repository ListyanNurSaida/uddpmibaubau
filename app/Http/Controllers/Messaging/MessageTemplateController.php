<?php

namespace App\Http\Controllers\Messaging;

use App\Actions\Messaging\ManageMessageTemplate;
use App\Http\Controllers\Controller;
use App\Models\MessageTemplate;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MessageTemplateController extends Controller
{
    public function __construct(protected ManageMessageTemplate $templates) {}

    public function index(Request $request): Response
    {
        Gate::authorize('message-templates.view');
        $user = $request->user();

        $records = TableQuery::fromRequest($request, sortable: ['code', 'name', 'updated_at'], searchable: ['code', 'name'], defaultSort: 'updated_at', defaultDirection: 'desc')
            ->apply(MessageTemplate::query()->with(['creator:id,name', 'reviewer:id,name'])
                ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')), fn (Builder $q) => $q->where('status', '!=', 'archived')));

        return Inertia::render('communications/templates', [
            'records' => $records->through(fn (MessageTemplate $template) => [
                ...$template->only(['id', 'code', 'version', 'name', 'channel', 'body', 'provider_template_name', 'status', 'review_note']),
                'status_label' => config("messaging.template_statuses.{$template->status}"),
                'creator' => $template->creator?->name,
                'reviewer' => $template->reviewer?->name,
                'reviewed_at' => $template->reviewed_at?->toIso8601String(),
                'updated_at' => $template->updated_at?->toIso8601String(),
                'is_mine' => ! $user->isSuperAdmin() && $template->created_by === $user->id,
            ]),
            'query' => $request->only(['search', 'status', 'sort', 'direction', 'per_page', 'page']),
            'placeholders' => config('messaging.placeholders'),
            'statuses' => config('messaging.template_statuses'),
            'channels' => [...config('messaging.channels'), 'both' => 'WhatsApp & SMS'],
            'smsMaxSegments' => (int) config('messaging.sms_max_segments'),
            'sample' => [
                'nama_penerima' => 'Ibu Wa Ode', 'rumah_sakit' => 'RSUD Kota Baubau', 'status_penggunaan' => 'digunakan',
                'tanggal_konfirmasi' => now()->locale('id')->translatedFormat('j M Y'), 'nomor_permintaan' => 'PMT26110001',
                'nama_udd' => (string) config('udd.name'), 'telepon_udd' => (string) (config('udd.phone') ?? '(0402) xxxxxx'),
            ],
            'can' => [
                'create' => $user->can('message-templates.create'),
                'update' => $user->can('message-templates.update'),
                'approve' => $user->can('message-templates.approve'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('message-templates.create');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('message_templates', 'code')],
            ...$this->rules(),
        ], attributes: $this->attributes());

        $this->templates->saveDraft(null, $data, $request->user());

        return back()->with('success', 'Draf template disimpan. Ajukan untuk disetujui sebelum dipakai.');
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.update');
        $this->templates->saveDraft($template, $request->validate($this->rules(), attributes: $this->attributes()), $request->user());

        return back()->with('success', 'Draf template diperbarui.');
    }

    public function submit(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.update');
        $this->templates->submit($template, $request->user());

        return back()->with('success', 'Template diajukan untuk persetujuan.');
    }

    public function approve(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.approve');
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $this->templates->approve($template, $request->user(), $note);

        return back()->with('success', 'Template disetujui dan siap dipakai.');
    }

    public function reject(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.approve');
        $this->templates->reject($template, $request->user(), $this->reason($request));

        return back()->with('success', 'Template dikembalikan ke pembuat.');
    }

    public function revise(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.update');
        $this->templates->revise($template, $request->user());

        return back()->with('success', 'Draf revisi dibuat. Versi lama tetap dipakai sampai revisi disetujui.');
    }

    public function archive(Request $request, MessageTemplate $template): RedirectResponse
    {
        Gate::authorize('message-templates.approve');
        $this->templates->archive($template, $request->user(), $this->reason($request));

        return back()->with('success', 'Template diarsipkan.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'channel' => ['required', Rule::in(['whatsapp', 'sms', 'both'])],
            'body' => ['required', 'string', 'min:20', 'max:1000'],
            'provider_template_name' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function attributes(): array
    {
        return ['code' => 'kode', 'name' => 'nama', 'channel' => 'kanal', 'body' => 'isi pesan', 'provider_template_name' => 'nama template di provider'];
    }

    protected function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
    }
}
