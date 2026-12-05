<?php

namespace App\Actions\Laboratory;

use App\Models\BloodUnit;
use App\Models\LabParameter;
use App\Models\LabTest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Input hasil laboratorium (status "menunggu validasi"). Parameter aktif
 * disalin ke detail agar riwayat tidak berubah bila konfigurasi diedit.
 */
class RecordLabTest
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data  abo, rh, notes, results[parameter_id] = {result, reagent_lot, notes}
     */
    public function handle(BloodUnit $unit, array $data, User $actor): LabTest
    {
        if ($unit->processing_status === 'voided') {
            throw ValidationException::withMessages(['unit' => 'Donasi asal kantong ini dibatalkan.']);
        }

        if ($unit->labTests()->where('status', 'submitted')->exists()) {
            throw ValidationException::withMessages(['unit' => 'Masih ada hasil yang menunggu validasi untuk kantong ini.']);
        }

        return DB::transaction(function () use ($unit, $data, $actor): LabTest {
            $test = LabTest::query()->create([
                'blood_unit_id' => $unit->id,
                'tested_at' => $data['tested_at'] ?? now(),
                'abo' => $data['abo'],
                'rh' => $data['rh'],
                'status' => 'submitted',
                'notes' => $data['notes'] ?? null,
                'entered_by' => $actor->id,
            ]);

            foreach (LabParameter::query()->where('is_active', true)->orderBy('sort_order')->get() as $parameter) {
                $input = $data['results'][$parameter->id] ?? [];
                $result = isset($input['result']) && $input['result'] !== '' ? (string) $input['result'] : null;

                $test->details()->create([
                    'lab_parameter_id' => $parameter->id,
                    'parameter' => $parameter->snapshot(),
                    'result' => $result,
                    'is_pass' => $parameter->evaluate($result),
                    'required_for_release' => $parameter->required_for_release,
                    'reagent_lot' => $input['reagent_lot'] ?? null,
                    'notes' => $input['notes'] ?? null,
                ]);
            }

            $this->auditLogger->log('lab_tests.submitted', $test, newValues: ['bag_number' => $unit->bag_number]);

            return $test;
        });
    }
}
