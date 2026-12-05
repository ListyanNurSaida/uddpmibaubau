<?php

namespace App\Actions\Collection;

use App\Actions\Donor\RefreshDonorSummary;
use App\Models\Donation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membatalkan catatan pengambilan darah yang keliru. Data tidak dihapus,
 * nomor donasi/kantong tidak dipakai ulang, dan alasan wajib diisi.
 */
class VoidDonation
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected RefreshDonorSummary $refreshSummary,
    ) {}

    public function handle(Donation $donation, string $reason, User $actor): Donation
    {
        if ($donation->isVoided()) {
            throw ValidationException::withMessages(['reason' => 'Donasi ini sudah dibatalkan.']);
        }

        $unit = $donation->bloodUnit;

        if ($unit !== null && ($unit->components()->exists() || $unit->labTests()->where('status', 'validated')->exists())) {
            throw ValidationException::withMessages(['reason' => 'Kantong dari donasi ini sudah diolah/diperiksa laboratorium. Gunakan transaksi pemusnahan di modul stok.']);
        }

        return DB::transaction(function () use ($donation, $reason, $actor, $unit): Donation {
            $previous = $donation->status;
            $unit?->forceFill(['processing_status' => 'voided'])->save();

            $donation->forceFill([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->save();

            $this->refreshSummary->handle($donation->donor);
            $this->auditLogger->log('donations.voided', $donation, oldValues: ['status' => $previous], newValues: ['status' => 'voided'], reason: $reason);

            return $donation;
        });
    }
}
