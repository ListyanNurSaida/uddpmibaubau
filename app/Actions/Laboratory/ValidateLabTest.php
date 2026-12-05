<?php

namespace App\Actions\Laboratory;

use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\LabTest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Validasi hasil laboratorium oleh petugas berwenang yang berbeda dari
 * penginput (prinsip empat mata).
 *
 * - Lulus: golongan darah kantong, produk, dan pendonor dikonfirmasi.
 * - Tidak lulus: semua produk dari kantong ini dinyatakan tidak layak.
 */
class ValidateLabTest
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected StockLedger $ledger,
    ) {}

    public function handle(LabTest $test, User $validator, ?string $note = null): LabTest
    {
        if ($test->status !== 'submitted') {
            throw ValidationException::withMessages(['test' => 'Hasil ini sudah diproses.']);
        }

        if (! $validator->isSuperAdmin() && $test->entered_by === $validator->id) {
            throw ValidationException::withMessages(['test' => 'Validasi harus dilakukan petugas lain, bukan penginput hasil.']);
        }

        return DB::transaction(function () use ($test, $validator, $note): LabTest {
            $test = LabTest::query()->lockForUpdate()->findOrFail($test->id);
            $details = $test->details()->get();
            $required = $details->where('required_for_release', true);

            if ($required->isEmpty()) {
                throw ValidationException::withMessages(['test' => 'Belum ada parameter wajib rilis yang dikonfigurasi sesuai SOP; hasil tidak dapat divalidasi.']);
            }

            if ($required->contains(fn ($detail) => $detail->is_pass === null)) {
                throw ValidationException::withMessages(['test' => 'Ada parameter wajib yang belum memiliki hasil.']);
            }

            $outcome = $required->every(fn ($detail) => $detail->is_pass === true) && $test->abo !== null && $test->rh !== null ? 'pass' : 'fail';

            $test->forceFill([
                'status' => 'validated',
                'outcome' => $outcome,
                'validated_by' => $validator->id,
                'validated_at' => now(),
                'validation_note' => $note,
            ])->save();

            /** @var BloodUnit $unit */
            $unit = BloodUnit::query()->lockForUpdate()->findOrFail($test->blood_unit_id);
            $unit->forceFill(['abo' => $test->abo, 'rh' => $test->rh, 'lab_status' => $outcome, 'lab_test_id' => $test->id])->save();

            $this->applyToComponents($unit, $outcome, $validator);
            $donorChange = $this->confirmDonorBloodGroup($unit, $test);

            $this->auditLogger->log('lab_tests.validated', $test, newValues: [
                'bag_number' => $unit->bag_number,
                'outcome' => $outcome,
                'blood_group' => $test->abo.$test->rh,
            ], metadata: $donorChange);

            return $test;
        });
    }

    protected function applyToComponents(BloodUnit $unit, string $outcome, User $validator): void
    {
        foreach ($unit->components()->get() as $component) {
            if (! $component->isInStock()) {
                continue;
            }

            if ($outcome === 'fail' && $component->status !== 'unfit') {
                $this->ledger->move($component, 'unfit', 'unfit', config('stock.in_stock_statuses'), $validator, [
                    'reason' => 'Hasil laboratorium tidak memenuhi syarat.',
                    'component' => ['abo' => $unit->abo, 'rh' => $unit->rh, 'status_reason' => 'Hasil laboratorium tidak memenuhi syarat.'],
                ]);

                continue;
            }

            if ($component->abo !== $unit->abo || $component->rh !== $unit->rh) {
                BloodComponent::query()->whereKey($component->id)->update(['abo' => $unit->abo, 'rh' => $unit->rh]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function confirmDonorBloodGroup(BloodUnit $unit, LabTest $test): array
    {
        $donor = $unit->donation->donor;
        $before = ['blood_group' => $donor->blood_group, 'rhesus' => $donor->rhesus];
        $changed = $donor->blood_group !== null && ($donor->blood_group !== $test->abo || $donor->rhesus !== $test->rh);

        $donor->forceFill(['blood_group' => $test->abo, 'rhesus' => $test->rh, 'blood_group_confirmed' => true])->save();

        return $changed ? ['donor_blood_group_changed' => true, 'donor_blood_group_before' => $before] : [];
    }
}
