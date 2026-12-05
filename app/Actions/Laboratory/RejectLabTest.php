<?php

namespace App\Actions\Laboratory;

use App\Models\LabTest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Mengembalikan hasil yang diragukan agar diperiksa/diinput ulang.
 */
class RejectLabTest
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(LabTest $test, User $validator, string $reason): LabTest
    {
        if ($test->status !== 'submitted') {
            throw ValidationException::withMessages(['reason' => 'Hasil ini sudah diproses.']);
        }

        $test->forceFill(['status' => 'rejected', 'validated_by' => $validator->id, 'validated_at' => now(), 'validation_note' => $reason])->save();
        $this->auditLogger->log('lab_tests.rejected', $test, reason: $reason);

        return $test;
    }
}
