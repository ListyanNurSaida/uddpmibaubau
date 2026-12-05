<?php

namespace App\Actions\Employee;

use App\Models\Employee;
use App\Models\EmployeeMutation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat mutasi unit kerja dan/atau jabatan, lalu memperbarui data pegawai.
 */
class RecordEmployeeMutation
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  array{work_unit_id: int, position_id: int, effective_date: string, decree_number?: string|null, reason: string}  $data
     */
    public function handle(User $actor, Employee $employee, array $data): EmployeeMutation
    {
        if ((int) $data['work_unit_id'] === $employee->work_unit_id && (int) $data['position_id'] === $employee->position_id) {
            throw ValidationException::withMessages(['work_unit_id' => 'Unit kerja atau jabatan baru harus berbeda dari saat ini.']);
        }

        return DB::transaction(function () use ($actor, $employee, $data): EmployeeMutation {
            $mutation = $employee->mutations()->create([
                'from_work_unit_id' => $employee->work_unit_id,
                'to_work_unit_id' => $data['work_unit_id'],
                'from_position_id' => $employee->position_id,
                'to_position_id' => $data['position_id'],
                'effective_date' => $data['effective_date'],
                'decree_number' => $data['decree_number'] ?? null,
                'reason' => $data['reason'],
                'created_by' => $actor->id,
            ]);

            $employee->forceFill([
                'work_unit_id' => $data['work_unit_id'],
                'position_id' => $data['position_id'],
            ])->save();

            $this->auditLogger->logModelChange('employees.mutated', $employee, ['mutation_id' => $mutation->id], $data['reason']);

            return $mutation;
        });
    }
}
