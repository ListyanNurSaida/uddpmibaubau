<?php

namespace App\Actions\Donor;

use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menggabungkan data pendonor ganda ke satu data utama.
 *
 * Seluruh skrining dan donasi dipindahkan ke data utama, kolom identitas
 * terpilih disalin, lalu data sekunder ditandai "digabung" dan diarsipkan
 * (tidak dihapus permanen) agar jejak audit dan nomor lama tetap dapat
 * ditelusuri.
 */
class MergeDonors
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected RefreshDonorSummary $refreshSummary,
    ) {}

    /**
     * @param  list<string>  $takeFromSecondary  kolom Donor::MERGEABLE yang nilainya diambil dari data sekunder
     */
    public function handle(Donor $primary, Donor $secondary, array $takeFromSecondary, string $reason, User $actor): Donor
    {
        $this->guard($primary, $secondary, $takeFromSecondary);

        return DB::transaction(function () use ($primary, $secondary, $takeFromSecondary, $reason, $actor): Donor {
            $primary = Donor::query()->lockForUpdate()->findOrFail($primary->id);
            $secondary = Donor::query()->lockForUpdate()->findOrFail($secondary->id);

            $before = $primary->only(Donor::MERGEABLE);
            $moved = [
                'screenings' => DonorScreening::query()->where('donor_id', $secondary->id)->update(['donor_id' => $primary->id]),
                'donations' => Donation::query()->where('donor_id', $secondary->id)->update(['donor_id' => $primary->id]),
            ];

            $copied = [];

            foreach ($takeFromSecondary as $column) {
                $copied[$column] = $secondary->{$column};
            }

            if (isset($copied['identity_number'])) {
                // Lepaskan nomor identitas dari data sekunder lebih dulu agar unique index tidak bentrok.
                $copied['identity_type'] ??= $secondary->identity_type;
                $secondary->forceFill(['identity_type' => null, 'identity_number' => null])->saveQuietly();
            }

            $primary->forceFill($copied);
            $primary->contact_consent = $primary->contact_consent || $secondary->contact_consent;
            $primary->notes = trim(collect([$primary->notes, "Digabung dari {$secondary->donor_number}"])->filter()->implode(' | '));
            $primary->save();

            $secondary->forceFill(['merged_into_id' => $primary->id, 'merged_at' => now(), 'is_active' => false])->save();
            $secondary->delete();

            $this->refreshSummary->handle($primary);

            $this->auditLogger->log('donors.merged', $primary, oldValues: $before, newValues: $primary->only(Donor::MERGEABLE), metadata: [
                'secondary_id' => $secondary->id,
                'secondary_number' => $secondary->donor_number,
                'moved' => $moved,
                'fields_from_secondary' => $takeFromSecondary,
                'actor_id' => $actor->id,
            ], reason: $reason);

            $this->auditLogger->log('donors.merged_into', $secondary, newValues: ['merged_into' => $primary->donor_number], reason: $reason);

            return $primary->refresh();
        });
    }

    /**
     * @param  list<string>  $takeFromSecondary
     */
    protected function guard(Donor $primary, Donor $secondary, array $takeFromSecondary): void
    {
        if ($primary->is($secondary)) {
            throw ValidationException::withMessages(['secondary_id' => 'Pilih dua data pendonor yang berbeda.']);
        }

        if ($primary->isMerged() || $secondary->isMerged() || $primary->trashed() || $secondary->trashed()) {
            throw ValidationException::withMessages(['secondary_id' => 'Data yang sudah digabung atau diarsipkan tidak dapat digabung lagi.']);
        }

        if ($primary->identity_number !== null && $secondary->identity_number !== null && $primary->identity_number !== $secondary->identity_number) {
            throw ValidationException::withMessages(['secondary_id' => 'Kedua data memiliki nomor identitas berbeda; kemungkinan orang yang berbeda. Perbaiki nomor identitas lebih dulu bila memang keliru.']);
        }

        if (array_diff($takeFromSecondary, Donor::MERGEABLE) !== []) {
            throw ValidationException::withMessages(['fields' => 'Kolom yang dipilih tidak dapat digabung.']);
        }
    }
}
