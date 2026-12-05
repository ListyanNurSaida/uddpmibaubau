<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Distribution\ConfirmHospitalUsage;
use App\Actions\Distribution\SubmitBloodRequest;
use App\Actions\Distribution\TransitionBloodRequest;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Distribution\BloodRequestController;
use App\Http\Controllers\Distribution\UsageConfirmationController;
use App\Http\Requests\Distribution\BloodRequestFormRequest;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal rumah sakit. Setiap query dibatasi pada rumah sakit akun yang login.
 */
class PortalRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $hospitalId = $request->user()->hospital_id;

        $records = TableQuery::fromRequest($request, sortable: ['created_at', 'needed_at'], searchable: ['request_number'], defaultSort: 'created_at')
            ->apply(BloodRequest::query()->forHospital($hospitalId)->with('items.componentType:id,code'));

        return Inertia::render('portal/index', [
            'hospital' => $request->user()->hospital->only(['id', 'name']),
            'records' => $records->through(fn (BloodRequest $item) => BloodRequestController::row($item)),
            'awaiting' => BloodRequestAllocation::query()->where('status', 'dispatched')->whereIn('hospital_status', ['dispatched', 'received'])
                ->whereHas('request', fn ($q) => $q->forHospital($hospitalId))->count(),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page']),
            'can' => ['create' => $request->user()->can('hospital-portal.create')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('hospital-portal.create');

        return Inertia::render('requests/form', ['options' => BloodRequestController::options(), 'mode' => 'portal']);
    }

    public function store(BloodRequestFormRequest $request, SubmitBloodRequest $submitter): RedirectResponse
    {
        Gate::authorize('hospital-portal.create');
        $data = [...$request->requestData(), 'hospital_id' => $request->user()->hospital_id];
        $bloodRequest = $submitter->handle('portal', $data, $request->file('attachments', []), $request->user());

        return to_route('portal.requests.show', $bloodRequest)->with('success', "Permintaan {$bloodRequest->request_number} terkirim ke UDD.");
    }

    public function show(Request $request, BloodRequest $bloodRequest): Response
    {
        $this->authorizeHospital($request, $bloodRequest);
        $bloodRequest->load(['items.componentType', 'attachments', 'dispatches', 'events.user:id,name',
            'allocations' => fn ($q) => $q->whereIn('status', ['dispatched'])->with(['component:id,component_number,abo,rh,expires_at', 'dispatch:id,dispatch_number', 'hospitalStatusUser:id,name'])]);

        return Inertia::render('portal/show', [
            'request' => BloodRequestController::detail($bloodRequest, full: true),
            'items' => $bloodRequest->items->map(fn ($item) => [
                'id' => $item->id,
                'component' => $item->componentType->code.' — '.$item->componentType->name,
                'blood_group' => $item->bloodGroupLabel(),
                'quantity' => $item->quantity,
                'dispatched' => $item->dispatched_quantity,
            ]),
            'allocations' => $bloodRequest->allocations->map(fn ($allocation) => BloodRequestController::allocationRow($allocation)),
            'dispatches' => $bloodRequest->dispatches->map(fn ($dispatch) => [
                'id' => $dispatch->id, 'dispatch_number' => $dispatch->dispatch_number, 'dispatched_at' => $dispatch->dispatched_at->toIso8601String(),
                'received_by_name' => $dispatch->received_by_name, 'has_evidence' => $dispatch->evidence_path !== null,
            ]),
            // Timeline portal tanpa catatan internal UDD yang tidak relevan bagi RS.
            'timeline' => collect(BloodRequestController::timeline($bloodRequest))->map(fn (array $event) => [...$event, 'user' => $event['actor_label'] === 'Petugas UDD' ? null : $event['user']])->all(),
            'can' => ['cancel' => in_array($bloodRequest->status, ['submitted', 'verified'], true), 'confirm' => true],
        ]);
    }

    public function cancel(Request $request, BloodRequest $bloodRequest, TransitionBloodRequest $transitions): RedirectResponse
    {
        $this->authorizeHospital($request, $bloodRequest);
        abort_unless(in_array($bloodRequest->status, ['submitted', 'verified'], true), 422, 'Permintaan yang sudah disetujui hanya dapat dibatalkan melalui UDD.');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];

        $transitions->cancel($bloodRequest, $request->user(), $reason);

        return back()->with('success', 'Permintaan dibatalkan.');
    }

    public function confirm(Request $request, BloodRequestAllocation $allocation, ConfirmHospitalUsage $confirm): RedirectResponse
    {
        $this->authorizeHospital($request, $allocation->request);
        [$status, $reason, $path] = UsageConfirmationController::validated($request);
        $confirm->handle($allocation, $status, $reason, $path, $request->user());

        return back()->with('success', 'Status kantong diperbarui.');
    }

    protected function authorizeHospital(Request $request, BloodRequest $bloodRequest): void
    {
        // 404 (bukan 403) agar keberadaan permintaan RS lain tidak terungkap.
        abort_unless($bloodRequest->hospital_id !== null && $bloodRequest->hospital_id === $request->user()->hospital_id, 404);
    }
}
