<?php

namespace App\Actions\Donor;

use App\Models\Donor;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Facades\DB;

class RegisterDonor
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, User $actor, bool $possibleDuplicateConfirmed = false): Donor
    {
        return DB::transaction(function () use ($data, $actor, $possibleDuplicateConfirmed): Donor {
            $donor = new Donor($data);
            $donor->donor_number = $this->numbers->next('donor', taken: fn (string $number) => Donor::withTrashed()->where('donor_number', $number)->exists());
            $donor->created_by = $actor->id;
            $donor->save();

            $this->auditLogger->log('donors.created', $donor, newValues: $donor->only(['donor_number', 'name', 'gender', 'default_category', 'identity_number']), metadata: [
                'possible_duplicate_confirmed' => $possibleDuplicateConfirmed,
            ]);

            return $donor;
        });
    }
}
