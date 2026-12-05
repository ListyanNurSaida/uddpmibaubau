<?php

namespace App\Actions\Distribution;

use App\Models\BloodRequestAllocation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\RequestTimeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Konfirmasi status kantong di rumah sakit (diterima/digunakan/dikembalikan/
 * dimusnahkan). Dilakukan pengguna portal rumah sakit, atau petugas UDD atas
 * dasar konfirmasi tertulis RS (wajib dicatat sumbernya).
 */
class ConfirmHospitalUsage
{
    public function __construct(
        protected RequestTimeline $timeline,
        protected AuditLogger $auditLogger,
    ) {}

    public function handle(BloodRequestAllocation $allocation, string $status, ?string $reason, ?string $evidencePath, User $actor): BloodRequestAllocation
    {
        $allowed = config("stock.hospital_transitions.{$allocation->hospital_status}", []);

        if ($allocation->status !== 'dispatched' || ! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'Status "'.config("stock.hospital_statuses.{$status}", $status).'" tidak dapat dipilih dari status saat ini ("'.config("stock.hospital_statuses.{$allocation->hospital_status}", '-').'").',
            ]);
        }

        if (in_array($status, ['returned', 'discarded'], true) && (blank($reason) || blank($evidencePath))) {
            throw ValidationException::withMessages(['reason' => 'Pengembalian/pemusnahan wajib disertai alasan dan bukti.']);
        }

        if (! $actor->isHospitalUser() && blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Petugas UDD wajib mencatat dasar konfirmasi dari rumah sakit (mis. formulir/telepon dengan nama petugas RS).']);
        }

        return DB::transaction(function () use ($allocation, $status, $reason, $evidencePath, $actor): BloodRequestAllocation {
            $allocation = BloodRequestAllocation::query()->lockForUpdate()->findOrFail($allocation->id);
            $from = $allocation->hospital_status;

            $allocation->forceFill([
                'hospital_status' => $status,
                'hospital_status_at' => now(),
                'hospital_status_by' => $actor->id,
                'hospital_status_reason' => $reason,
                'hospital_evidence_path' => $evidencePath ?? $allocation->hospital_evidence_path,
            ])->save();

            $this->timeline->record($allocation->request, 'hospital_'.$status, $from, $status, collect([$allocation->component->component_number, $reason])->filter()->implode(': '), $actor, $allocation);
            $this->auditLogger->log('blood_usage.confirmed', $allocation, oldValues: ['hospital_status' => $from], newValues: [
                'hospital_status' => $status,
                'component_number' => $allocation->component->component_number,
                'by_hospital_user' => $actor->isHospitalUser(),
            ], reason: $reason);

            return $allocation;
        });
    }
}
