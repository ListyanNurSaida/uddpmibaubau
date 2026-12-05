<?php

namespace App\Actions\Collection;

use App\Actions\Donor\RefreshDonorSummary;
use App\Models\BloodUnit;
use App\Models\Donation;
use App\Models\DonorScreening;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat pengambilan darah dari skrining "layak" pada kunjungan yang sama.
 * Nomor donasi selalu dibuat sistem; nomor kantong dibuat sistem atau
 * dipindai dari label kantong pra-cetak. Keduanya unik selamanya.
 */
class RecordDonation
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected AuditLogger $auditLogger,
        protected RefreshDonorSummary $refreshSummary,
    ) {}

    /**
     * @param  array<string, mixed>  $data  tervalidasi oleh StoreDonationRequest
     */
    public function handle(DonorScreening $screening, array $data, User $actor): Donation
    {
        $this->guard($screening);

        try {
            return DB::transaction(function () use ($screening, $data, $actor): Donation {
                $screening = DonorScreening::query()->lockForUpdate()->findOrFail($screening->id);

                if ($screening->donation()->exists()) {
                    throw ValidationException::withMessages(['screening' => 'Skrining ini sudah memiliki data pengambilan darah.']);
                }

                $startedAt = $data['started_at'];
                $bagNumber = filled($data['bag_number'] ?? null)
                    ? strtoupper(trim($data['bag_number']))
                    : $this->numbers->next('bag', taken: fn (string $number) => Donation::query()->where('bag_number', $number)->exists());

                $donation = Donation::query()->create([
                    'donation_number' => $this->numbers->next('donation', $startedAt, fn (string $number) => Donation::query()->where('donation_number', $number)->exists()),
                    'bag_number' => $bagNumber,
                    'donor_id' => $screening->donor_id,
                    'screening_id' => $screening->id,
                    'category' => $screening->category,
                    'bag_type_id' => $data['bag_type_id'] ?? null,
                    'volume_ml' => $data['volume_ml'] ?? null,
                    'started_at' => $startedAt,
                    'ended_at' => $data['ended_at'] ?? null,
                    'status' => $data['status'],
                    'incomplete_reason' => $data['status'] === 'incomplete' ? $data['incomplete_reason'] : null,
                    'location_type' => $data['location_type'] ?? $screening->location_type,
                    'location_name' => $data['location_name'] ?? $screening->location_name,
                    'collector_id' => $data['collector_id'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'recorded_by' => $actor->id,
                ]);

                if ($donation->status === 'completed') {
                    // Kantong primer masuk alur laboratorium & pengolahan.
                    BloodUnit::query()->create(['donation_id' => $donation->id, 'bag_number' => $donation->bag_number, 'collected_at' => $donation->started_at]);
                }

                $this->refreshSummary->handle($screening->donor);

                $this->auditLogger->log('donations.recorded', $donation, newValues: $donation->only([
                    'donation_number', 'bag_number', 'category', 'status', 'volume_ml', 'bag_type_id', 'collector_id',
                ]), metadata: ['bag_number_source' => filled($data['bag_number'] ?? null) ? 'scanned' : 'generated']);

                return $donation;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['bag_number' => 'Nomor kantong sudah terpakai. Pindai/isi nomor kantong lain.']);
        }
    }

    protected function guard(DonorScreening $screening): void
    {
        if (! $screening->isEligible()) {
            throw ValidationException::withMessages(['screening' => 'Pengambilan darah hanya dapat dicatat dari skrining dengan keputusan "Layak donor".']);
        }

        $validDays = (int) config('donor.screening_valid_days', 0);

        if ($screening->screened_at->copy()->startOfDay()->addDays($validDays)->endOfDay()->isPast()) {
            throw ValidationException::withMessages(['screening' => 'Skrining sudah tidak berlaku untuk kunjungan ini. Lakukan skrining ulang.']);
        }

        $donor = $screening->donor;

        if ($donor->isMerged() || $donor->trashed()) {
            throw ValidationException::withMessages(['screening' => 'Data pendonor sudah digabung/diarsipkan.']);
        }
    }
}
