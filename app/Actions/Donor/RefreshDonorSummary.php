<?php

namespace App\Actions\Donor;

use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;

/**
 * Menyegarkan ringkasan pada data pendonor (kelayakan terakhir, jumlah dan
 * tanggal donasi terakhir) dari transaksi skrining dan donasi.
 */
class RefreshDonorSummary
{
    public function handle(Donor $donor): void
    {
        /** @var DonorScreening|null $screening */
        $screening = $donor->screenings()->latest('screened_at')->latest('id')->first();
        $completed = Donation::query()->where('donor_id', $donor->id)->where('status', 'completed');

        $donor->forceFill([
            'eligibility_status' => $screening?->decision ?? 'unknown',
            'deferred_until' => $screening?->decision === 'temporarily_deferred' ? $screening->deferred_until : null,
            'last_screened_at' => $screening?->screened_at,
            'donation_count' => (clone $completed)->count(),
            'last_donation_at' => (clone $completed)->max('started_at'),
        ])->save();
    }
}
