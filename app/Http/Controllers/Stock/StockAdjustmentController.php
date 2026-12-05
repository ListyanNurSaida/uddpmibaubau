<?php

namespace App\Http\Controllers\Stock;

use App\Actions\Stock\ReviewStockAdjustment;
use App\Http\Controllers\Controller;
use App\Models\BloodComponent;
use App\Models\StockAdjustment;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockAdjustmentController extends Controller
{
    public function __construct(protected ReviewStockAdjustment $reviewer) {}

    public function index(Request $request): Response
    {
        Gate::authorize('stock-adjustments.view');
        $status = in_array($request->input('status'), ['pending', 'approved', 'rejected'], true) ? $request->input('status') : 'pending';

        $records = TableQuery::fromRequest($request, sortable: ['created_at'], searchable: [], defaultSort: 'created_at')
            ->apply(StockAdjustment::query()->where('status', $status)->with(['component.componentType:id,name', 'requester:id,name', 'reviewer:id,name']));

        return Inertia::render('stock/adjustments', [
            'records' => $records->through(fn (StockAdjustment $adjustment) => [
                ...$adjustment->only(['id', 'direction', 'reason', 'status', 'review_note']),
                'component' => ['id' => $adjustment->component->id, 'number' => $adjustment->component->component_number, 'type' => $adjustment->component->componentType?->name, 'status' => $adjustment->component->status],
                'requester' => $adjustment->requester?->name,
                'reviewer' => $adjustment->reviewer?->name,
                'created_at' => $adjustment->created_at?->toIso8601String(),
                'reviewed_at' => $adjustment->reviewed_at?->toIso8601String(),
                'can_review' => $adjustment->status === 'pending' && ($request->user()->isSuperAdmin() || $adjustment->requested_by !== $request->user()->id),
            ]),
            'status' => $status,
            'query' => $request->only(['status', 'sort', 'direction', 'per_page', 'page']),
            'can' => ['approve' => $request->user()->can('stock-adjustments.approve'), 'reject' => $request->user()->can('stock-adjustments.reject')],
        ]);
    }

    public function store(Request $request, BloodComponent $component): RedirectResponse
    {
        Gate::authorize('stock-adjustments.create');
        $validated = $request->validate([
            'direction' => ['required', Rule::in(['out', 'in'])],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ], attributes: ['direction' => 'jenis penyesuaian', 'reason' => 'alasan', 'evidence' => 'bukti (berita acara/foto)']);

        $path = $request->file('evidence')->store('stock-evidence', 'local');
        $this->reviewer->request($component, $validated['direction'], $validated['reason'], $path, $request->user());

        return back()->with('success', 'Pengajuan penyesuaian dikirim dan menunggu persetujuan.');
    }

    public function approve(Request $request, StockAdjustment $adjustment): RedirectResponse
    {
        Gate::authorize('stock-adjustments.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->reviewer->approve($adjustment, $request->user(), $validated['note'] ?? null);

        return back()->with('success', 'Penyesuaian disetujui dan dicatat di kartu stok.');
    }

    public function reject(Request $request, StockAdjustment $adjustment): RedirectResponse
    {
        Gate::authorize('stock-adjustments.reject');
        $validated = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']], attributes: ['note' => 'alasan penolakan']);
        $this->reviewer->reject($adjustment, $request->user(), $validated['note']);

        return back()->with('success', 'Pengajuan penyesuaian ditolak.');
    }

    public function evidence(StockAdjustment $adjustment): StreamedResponse
    {
        Gate::authorize('stock-adjustments.view');
        abort_unless(Storage::disk('local')->exists($adjustment->evidence_path), 404);

        return Storage::disk('local')->response($adjustment->evidence_path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
