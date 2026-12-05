<?php

namespace App\Http\Controllers\Distribution;

use App\Actions\Distribution\DispatchAllocations;
use App\Http\Controllers\Controller;
use App\Models\BloodDispatch;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Services\Audit\AuditLogger;
use App\Support\Barcode\Code128;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DispatchController extends Controller
{
    public function store(Request $request, BloodRequest $bloodRequest, DispatchAllocations $dispatcher): RedirectResponse
    {
        Gate::authorize('blood-dispatch.create');
        $validated = $request->validate([
            'allocation_ids' => ['required', 'array', 'min:1'],
            'allocation_ids.*' => ['integer'],
            'received_by_name' => ['required', 'string', 'max:150'],
            'transport_note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['allocation_ids' => 'kantong', 'received_by_name' => 'nama penerima/kurir', 'transport_note' => 'catatan pengiriman']);

        $dispatch = $dispatcher->handle($bloodRequest, array_map('intval', $validated['allocation_ids']), $validated['received_by_name'], $validated['transport_note'] ?? null, $request->user());

        return to_route('dispatches.show', $dispatch)->with('success', "Serah terima {$dispatch->dispatch_number} dicatat. Cetak dokumen untuk ditandatangani.");
    }

    /**
     * Dokumen serah terima (berita acara/surat jalan) untuk dicetak.
     */
    public function show(Request $request, BloodDispatch $dispatch): Response
    {
        Gate::authorize('blood-dispatch.print');
        $dispatch->load(['request', 'hospital', 'dispatcher:id,name', 'allocations.component.componentType:id,code,name']);

        return Inertia::render('requests/dispatch', [
            'dispatch' => [
                'id' => $dispatch->id,
                'dispatch_number' => $dispatch->dispatch_number,
                'dispatched_at' => $dispatch->dispatched_at->toIso8601String(),
                'received_by_name' => $dispatch->received_by_name,
                'transport_note' => $dispatch->transport_note,
                'dispatcher' => $dispatch->dispatcher?->name,
                'hospital' => $dispatch->hospital?->name,
                'request_id' => $dispatch->blood_request_id,
                'request_number' => $dispatch->request->request_number,
                'patient' => $dispatch->request->maskedPatientReference(),
                'has_evidence' => $dispatch->evidence_path !== null,
                'barcode' => Code128::dataUri($dispatch->dispatch_number, 2, 40),
            ],
            'items' => $dispatch->allocations->map(fn (BloodRequestAllocation $allocation) => [
                'component_number' => $allocation->component->component_number,
                'component' => $allocation->component->componentType->code.' — '.$allocation->component->componentType->name,
                'blood_group' => $allocation->component->bloodGroupLabel(),
                'volume_ml' => $allocation->component->volume_ml,
                'expires_at' => $allocation->component->expires_at->toIso8601String(),
                'compatibility' => config("stock.compatibility_results.{$allocation->compatibility}"),
            ]),
            'udd' => ['name' => config('udd.name'), 'address' => config('udd.address'), 'phone' => config('udd.phone')],
            'can' => ['upload' => $request->user()->can('blood-dispatch.create')],
        ]);
    }

    /**
     * Unggah dokumen serah terima yang sudah ditandatangani penerima.
     */
    public function evidence(Request $request, BloodDispatch $dispatch, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('blood-dispatch.create');
        $request->validate(['evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096']], attributes: ['evidence' => 'bukti serah terima']);

        $old = $dispatch->evidence_path;
        $dispatch->forceFill(['evidence_path' => $request->file('evidence')->store('dispatch-evidence', 'local')])->save();
        $auditLogger->log('blood_dispatches.evidence_uploaded', $dispatch, metadata: ['replaced' => $old !== null]);

        return back()->with('success', 'Bukti serah terima diunggah.');
    }

    public function downloadEvidence(Request $request, BloodDispatch $dispatch): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('blood-requests.view') || $user->can('distributions.view') || ($user->isHospitalUser() && $user->hospital_id === $dispatch->hospital_id), 403);
        abort_unless($dispatch->evidence_path && Storage::disk('local')->exists($dispatch->evidence_path), 404);

        return Storage::disk('local')->response($dispatch->evidence_path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
