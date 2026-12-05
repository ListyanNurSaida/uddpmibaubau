<?php

namespace App\Http\Controllers\Distribution;

use App\Actions\Distribution\ConfirmHospitalUsage;
use App\Http\Controllers\Controller;
use App\Models\BloodRequestAllocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pencatatan konfirmasi RS oleh petugas UDD (bila RS belum memakai portal).
 */
class UsageConfirmationController extends Controller
{
    public function store(Request $request, BloodRequestAllocation $allocation, ConfirmHospitalUsage $confirm): RedirectResponse
    {
        Gate::authorize('usage-confirmations.create');
        [$status, $reason, $path] = self::validated($request);
        $confirm->handle($allocation, $status, $reason, $path, $request->user());

        return back()->with('success', 'Konfirmasi rumah sakit dicatat.');
    }

    public function evidence(Request $request, BloodRequestAllocation $allocation): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('blood-requests.view') || $user->can('distributions.view') || ($user->isHospitalUser() && $user->hospital_id === $allocation->request->hospital_id), 403);
        abort_unless($allocation->hospital_evidence_path && Storage::disk('local')->exists($allocation->hospital_evidence_path), 404);

        return Storage::disk('local')->response($allocation->hospital_evidence_path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    public static function validated(Request $request): array
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['received', 'used', 'returned', 'discarded'])],
            'reason' => ['nullable', 'required_if:status,returned,discarded', 'string', 'max:500'],
            'evidence' => ['nullable', 'required_if:status,returned,discarded', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ], attributes: ['status' => 'status', 'reason' => 'alasan/keterangan', 'evidence' => 'bukti']);

        $path = $request->file('evidence')?->store('usage-evidence', 'local');

        return [$validated['status'], $validated['reason'] ?? null, $path];
    }
}
