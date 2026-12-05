<?php

namespace App\Http\Controllers\Publication;

use App\Actions\Publication\PublicationWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Publication\StorePublicationRequest;
use App\Models\Activity;
use App\Models\Publication;
use App\Models\StockAnnouncement;
use App\Services\Audit\AuditLogger;
use App\Services\Publication\PublicationRenderer;
use App\Services\Stock\StockAnnouncementService;
use App\Support\Barcode\QrMatrix;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('publications.view');

        $table = TableQuery::fromRequest(
            $request,
            sortable: ['code', 'title', 'category', 'preset_key', 'status', 'version', 'updated_at'],
            searchable: ['code', 'title'],
            defaultSort: 'updated_at',
            defaultDirection: 'desc',
        );

        $category = $request->string('category')->toString();
        $status = $request->string('status')->toString();
        $onlyTemplates = $request->boolean('templates');

        $query = Publication::query()
            ->with(['creator:id,name', 'activity:id,code,title'])
            ->when(in_array($category, array_keys(config('publications.categories')), true), fn (Builder $q) => $q->where('category', $category))
            ->when(in_array($status, array_keys(config('publications.statuses')), true), fn (Builder $q) => $q->where('status', $status))
            ->when($onlyTemplates, fn (Builder $q) => $q->where('is_template', true));

        $publications = $table->apply($query)->through(fn (Publication $pub) => [
            'id' => $pub->id,
            'code' => $pub->code,
            'title' => $pub->title,
            'category' => $pub->category,
            'category_label' => config("publications.categories.{$pub->category}", $pub->category),
            'preset_key' => $pub->preset_key,
            'preset_label' => config("publications.presets.{$pub->preset_key}.label", $pub->preset_key),
            'width_px' => $pub->width_px,
            'height_px' => $pub->height_px,
            'aspect_ratio' => $pub->aspect_ratio,
            'is_template' => $pub->is_template,
            'version' => $pub->version,
            'status' => $pub->status,
            'status_label' => config("publications.statuses.{$pub->status}", $pub->status),
            'creator_name' => $pub->creator?->name ?? '—',
            'activity' => $pub->activity ? ['id' => $pub->activity->id, 'code' => $pub->activity->code, 'title' => $pub->activity->title] : null,
            'updated_at' => $pub->updated_at?->toIso8601String(),
        ]);

        return Inertia::render('publications/index', [
            'publications' => $publications,
            'officialTemplates' => collect(config('publications.official_templates'))->map(fn ($t, $key) => [
                'key' => $key,
                'name' => $t['name'],
                'category' => $t['category'],
                'category_label' => config("publications.categories.{$t['category']}", $t['category']),
                'preset_key' => $t['preset_key'],
                'preset_label' => config("publications.presets.{$t['preset_key']}.label", $t['preset_key']),
                'description' => $t['description'],
            ])->values(),
            'savedTemplates' => Publication::query()->where('is_template', true)->orderByDesc('updated_at')->limit(12)->get(['id', 'code', 'title', 'category', 'preset_key', 'width_px', 'height_px']),
            'filters' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $request->input('per_page'),
                'category' => $category ?: null,
                'status' => $status ?: null,
                'templates' => $onlyTemplates ? 1 : null,
            ],
            'options' => [
                'categories' => config('publications.categories'),
                'statuses' => config('publications.statuses'),
            ],
            'can' => [
                'create' => $request->user()->can('publications.create'),
            ],
            'activeAnnouncements' => app(StockAnnouncementService::class)->activePublic()->map(fn (array $item) => [
                'id' => $item['id'],
                'code' => $item['code'],
                'title' => $item['title'],
                'blood_groups' => $item['blood_groups'],
                'ends_at' => $item['ends_at']?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function create(Request $request, PublicationWorkflow $workflow, StockAnnouncementService $announcementService): Response
    {
        Gate::authorize('publications.create');

        $templateKey = $request->string('template')->toString();
        $official = config("publications.official_templates.{$templateKey}");
        $fromId = $request->integer('from');
        $saved = $fromId ? Publication::query()->find($fromId) : null;
        $announcementId = $request->integer('announcement_id');
        $announcement = $announcementId
            ? StockAnnouncement::query()->whereIn('status', ['approved', 'needs_review'])->find($announcementId)
            : null;

        $initial = [
            'title' => $announcement ? $announcement->title : ($saved ? $saved->title.' (Baru)' : ($official['name'] ?? 'Materi Publikasi Baru')),
            'category' => $announcement ? 'stock_need' : ($saved?->category ?? ($official['category'] ?? 'blood_stock')),
            'preset_key' => $saved?->preset_key ?? ($official['preset_key'] ?? ($announcement ? 'instagram_square' : 'instagram_square')),
            'width_px' => $saved?->width_px ?? (int) config('publications.presets.'.($official['preset_key'] ?? 'instagram_square').'.width_px', 1080),
            'height_px' => $saved?->height_px ?? (int) config('publications.presets.'.($official['preset_key'] ?? 'instagram_square').'.height_px', 1080),
            'is_template' => false,
            'source_publication_id' => $saved?->id,
            'activity_id' => $request->integer('activity_id') ?: null,
            'design_data' => $announcement
                ? $announcementService->toPublicationDesign($announcement)
                : ($saved?->design_data ?? ($official['design_data'] ?? config('publications.official_templates.pmi_stock_update.design_data'))),
        ];

        return Inertia::render('publications/editor', [
            'publication' => null,
            'initial' => $initial,
            'stockSnapshot' => $workflow->buildStockSnapshot(),
            'assets' => [],
            'versions' => [],
            'approvals' => [],
            'presets' => config('publications.presets'),
            'categories' => config('publications.categories'),
            'dimensions' => config('publications.dimensions'),
            'activities' => Activity::query()->orderByDesc('starts_at')->limit(40)->get(['id', 'code', 'title']),
            'udd' => [
                'name' => config('udd.name'),
                'short_name' => config('udd.short_name'),
                'city' => config('udd.city'),
                'phone' => config('udd.phone'),
                'whatsapp' => config('udd.whatsapp'),
                'logo_url' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
            ],
            'can' => [
                'update' => true,
                'approve' => false,
                'reject' => false,
                'export' => false,
                'create' => true,
            ],
        ]);
    }

    public function store(StorePublicationRequest $request, PublicationWorkflow $workflow): RedirectResponse
    {
        $publication = $workflow->create($request->validated(), $request->user());

        return to_route('publications.edit', $publication)->with('success', "Desain \"{$publication->title}\" disimpan sebagai draf.");
    }

    public function edit(Request $request, Publication $publication, PublicationWorkflow $workflow): Response
    {
        Gate::authorize('publications.view');

        $publication->load(['assets', 'versions.creator:id,name', 'approvals.actor:id,name', 'activity:id,code,title']);
        $stockSnapshot = $publication->stock_snapshot ?? $workflow->buildStockSnapshot();

        return Inertia::render('publications/editor', [
            'publication' => [
                'id' => $publication->id,
                'code' => $publication->code,
                'title' => $publication->title,
                'category' => $publication->category,
                'preset_key' => $publication->preset_key,
                'width_px' => $publication->width_px,
                'height_px' => $publication->height_px,
                'aspect_ratio' => $publication->aspect_ratio,
                'is_template' => $publication->is_template,
                'activity_id' => $publication->activity_id,
                'design_data' => $publication->design_data,
                'version' => $publication->version,
                'status' => $publication->status,
                'status_label' => config("publications.statuses.{$publication->status}", $publication->status),
                'approval_note' => $publication->approval_note,
                'approved_at' => $publication->approved_at?->toIso8601String(),
            ],
            'initial' => null,
            'stockSnapshot' => $stockSnapshot,
            'assets' => $publication->assets->map(fn ($asset) => [
                'id' => $asset->id,
                'original_name' => $asset->original_name,
                'preview_url' => route('publications.assets.show', $asset),
            ]),
            'versions' => $publication->versions->map(fn ($v) => [
                'id' => $v->id,
                'version' => $v->version,
                'title' => $v->title,
                'width_px' => $v->width_px,
                'height_px' => $v->height_px,
                'change_note' => $v->change_note,
                'creator_name' => $v->creator?->name ?? '—',
                'created_at' => $v->created_at?->toIso8601String(),
            ]),
            'approvals' => $publication->approvals->map(fn ($ap) => [
                'id' => $ap->id,
                'action' => $ap->action,
                'from_status' => $ap->from_status,
                'to_status' => $ap->to_status,
                'note' => $ap->note,
                'actor_name' => $ap->actor?->name ?? '—',
                'acted_at' => $ap->acted_at?->toIso8601String(),
            ]),
            'presets' => config('publications.presets'),
            'categories' => config('publications.categories'),
            'dimensions' => config('publications.dimensions'),
            'activities' => Activity::query()->orderByDesc('starts_at')->limit(40)->get(['id', 'code', 'title']),
            'udd' => [
                'name' => config('udd.name'),
                'short_name' => config('udd.short_name'),
                'city' => config('udd.city'),
                'phone' => config('udd.phone'),
                'whatsapp' => config('udd.whatsapp'),
                'logo_url' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
            ],
            'can' => [
                'update' => $request->user()->can('publications.update') && $publication->canEditDirectly(),
                'approve' => $request->user()->can('publications.approve'),
                'reject' => $request->user()->can('publications.reject'),
                'export' => $request->user()->can('publications.export') && $publication->canExportOfficial(),
                'create' => $request->user()->can('publications.create'),
            ],
        ]);
    }

    public function update(StorePublicationRequest $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        $workflow->update(
            $publication,
            $request->validated(),
            $request->user(),
            $request->boolean('save_new_version'),
            $request->input('change_note'),
        );

        return back()->with('success', 'Desain publikasi disimpan.');
    }

    public function duplicate(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.create');
        $copy = $workflow->duplicate($publication, $request->user(), $request->boolean('as_template'));

        return to_route('publications.edit', $copy)->with('success', $request->boolean('as_template') ? 'Disimpan sebagai template baru.' : 'Materi berhasil diduplikasi.');
    }

    public function revise(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.update');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->revise($publication, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Revisi versi baru dibuka sebagai draf.');
    }

    public function refreshStock(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.update');
        abort_unless($publication->canEditDirectly(), 422, 'Stok hanya dapat disegarkan pada draf atau materi ditolak.');
        $workflow->refreshStockSnapshot($publication, $request->user());

        return back()->with('success', 'Data stok publik tervalidasi diperbarui.');
    }

    public function submit(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.update');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->submit($publication, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Materi publikasi diajukan untuk persetujuan.');
    }

    public function approve(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->approve($publication, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Materi publikasi disetujui dan siap diekspor.');
    }

    public function reject(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penolakan']);
        $workflow->reject($publication, $validated['reason'], $request->user());

        return back()->with('success', 'Materi publikasi ditolak dan dikembalikan untuk perbaikan.');
    }

    public function archive(Request $request, Publication $publication, PublicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('publications.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $workflow->archive($publication, $validated['note'] ?? null, $request->user());

        return back()->with('success', 'Materi publikasi diarsipkan.');
    }

    public function export(
        Request $request,
        Publication $publication,
        PublicationRenderer $renderer,
        AuditLogger $auditLogger,
    ): HttpResponse {
        Gate::authorize('publications.export');

        if (! $publication->canExportOfficial()) {
            abort(422, 'Materi publikasi harus berstatus disetujui sebelum diekspor.');
        }

        $format = strtolower($request->string('format', 'png')->toString());
        abort_unless(in_array($format, ['png', 'jpg', 'pdf'], true), 422, 'Format ekspor harus png, jpg, atau pdf.');

        [$binary, $mime, $ext] = match ($format) {
            'jpg' => [$renderer->toJpg($publication), 'image/jpeg', 'jpg'],
            'pdf' => [$renderer->toPdf($publication), 'application/pdf', 'pdf'],
            default => [$renderer->toPng($publication), 'image/png', 'png'],
        };

        $filename = Str::slug($publication->code.'-'.$publication->title)."-{$publication->width_px}x{$publication->height_px}.{$ext}";

        $auditLogger->log('publications.exported', $publication, metadata: [
            'format' => $format,
            'width_px' => $publication->width_px,
            'height_px' => $publication->height_px,
            'bytes' => strlen($binary),
        ]);

        return response($binary, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function qrPreview(Request $request): HttpResponse
    {
        Gate::authorize('publications.view');

        $target = $request->string('target', 'home')->toString();
        $url = trim($request->string('url')->toString());

        $payload = $url !== '' ? $url : match ($target) {
            'stock' => route('public.stock'),
            'schedules' => route('public.schedules'),
            'requirements' => route('public.requirements'),
            'request' => route('public.blood-request.create'),
            default => route('home'),
        };

        return response(QrMatrix::svg($payload, 4, 2), 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
