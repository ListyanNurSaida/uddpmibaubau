<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Actions\Distribution\SubmitBloodRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Distribution\BloodRequestFormRequest;
use App\Models\BloodRequest;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Formulir permintaan darah masyarakat (PRD 8.3). Selalu masuk antrean
 * "menunggu verifikasi" dan tidak mengurangi stok.
 */
class PublicBloodRequestController extends Controller
{
    public function create(): View
    {
        return view('public.blood-request', [
            'hospitals' => Hospital::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'components' => ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name']),
            'urgencies' => config('stock.urgencies'),
        ]);
    }

    public function store(BloodRequestFormRequest $request, SubmitBloodRequest $submitter): RedirectResponse
    {
        $bloodRequest = $submitter->handle('public', $request->requestData(), $request->file('attachments', []), null);

        return to_route('public.blood-request.sent')->with('request_number', $bloodRequest->request_number);
    }

    public function sent(Request $request): View|RedirectResponse
    {
        $number = $request->session()->get('request_number');

        return $number ? view('public.blood-request-sent', ['requestNumber' => $number]) : to_route('public.blood-request.create');
    }

    /**
     * Cek status permintaan publik dengan nomor permintaan + 4 digit terakhir
     * telepon pemohon. Hanya status umum yang ditampilkan.
     */
    public function status(Request $request): View
    {
        return view('public.blood-request-status', ['result' => $request->session()->get('status_result')]);
    }

    public function lookup(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'request_number' => ['required', 'string', 'max:30'],
            'phone_last4' => ['required', 'digits:4'],
            'website' => ['prohibited'],
        ], attributes: ['request_number' => 'nomor permintaan', 'phone_last4' => '4 digit terakhir telepon']);

        $bloodRequest = BloodRequest::query()
            ->where('request_number', strtoupper(trim($validated['request_number'])))
            ->where('source', 'public')
            ->first();

        $matches = $bloodRequest !== null
            && $bloodRequest->requester_phone_masked !== null
            && hash_equals(substr($bloodRequest->requester_phone_masked, -4), $validated['phone_last4']);

        if (! $matches) {
            // Pesan yang sama untuk nomor tidak ada maupun telepon salah (cegah penebakan).
            return back()->withInput($request->only('request_number'))
                ->withErrors(['request_number' => 'Data tidak ditemukan. Periksa nomor permintaan dan 4 digit terakhir telepon yang Anda isi di formulir.']);
        }

        $auditLogger->log('blood_requests.public_status_checked', $bloodRequest);

        return to_route('public.blood-request.status')->with('status_result', [
            'request_number' => $bloodRequest->request_number,
            'submitted_at' => $bloodRequest->created_at?->toIso8601String(),
            ...self::publicStatus($bloodRequest->status),
        ]);
    }

    /**
     * Status umum untuk pemohon, tanpa rincian klinis, rumah sakit, atau alasan internal.
     *
     * @return array{label: string, description: string, tone: string}
     */
    public static function publicStatus(string $status): array
    {
        return match ($status) {
            'pending_verification', 'submitted' => ['label' => 'Menunggu verifikasi', 'description' => 'Petugas akan memeriksa permintaan dan menghubungi Anda melalui nomor yang dicantumkan.', 'tone' => 'info'],
            'verified', 'approved' => ['label' => 'Sedang diproses', 'description' => 'Permintaan telah diverifikasi dan sedang disiapkan oleh petugas.', 'tone' => 'info'],
            'partially_fulfilled' => ['label' => 'Diserahkan sebagian', 'description' => 'Sebagian kebutuhan telah diserahkan ke rumah sakit. Petugas terus memproses sisanya.', 'tone' => 'warning'],
            'fulfilled' => ['label' => 'Diserahkan ke rumah sakit', 'description' => 'Darah telah diserahkan ke rumah sakit. Informasi klinis disampaikan oleh rumah sakit yang merawat.', 'tone' => 'success'],
            'closed' => ['label' => 'Permintaan ditutup', 'description' => 'Untuk informasi lebih lanjut, silakan menghubungi UDD.', 'tone' => 'neutral'],
            'cancelled' => ['label' => 'Dibatalkan', 'description' => 'Permintaan telah dibatalkan.', 'tone' => 'neutral'],
            default => ['label' => 'Tidak dapat diproses', 'description' => 'Silakan menghubungi UDD untuk penjelasan lebih lanjut.', 'tone' => 'danger'],
        };
    }
}
