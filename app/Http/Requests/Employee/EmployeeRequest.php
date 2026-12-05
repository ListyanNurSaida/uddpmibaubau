<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah/ubah pegawai. Unit kerja dan jabatan hanya diisi saat
 * pegawai dibuat; perubahan berikutnya melalui mutasi.
 */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee
            ? $this->user()->can('update', $employee)
            : $this->user()->can('create', Employee::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $isCreating = ! $employee instanceof Employee;

        return [
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('employees')->ignore($employee)],
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('employees')->ignore($employee)],
            'address' => ['nullable', 'string', 'max:1000'],
            'work_unit_id' => [Rule::requiredIf($isCreating), Rule::prohibitedIf(! $isCreating), Rule::exists('work_units', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'position_id' => [Rule::requiredIf($isCreating), Rule::prohibitedIf(! $isCreating), Rule::exists('positions', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'employment_status_id' => ['required', Rule::exists('employment_statuses', 'id')->whereNull('deleted_at')],
            'supervisor_id' => ['nullable', Rule::exists('employees', 'id')->whereNull('deleted_at'), Rule::notIn([$employee?->getKey()])],
            'work_location_id' => ['nullable', Rule::exists('work_locations', 'id')->whereNull('deleted_at')],
            'work_shift_id' => ['nullable', Rule::exists('work_shifts', 'id')->whereNull('deleted_at')],
            'joined_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_number' => 'nomor pegawai',
            'name' => 'nama',
            'gender' => 'jenis kelamin',
            'birth_place' => 'tempat lahir',
            'birth_date' => 'tanggal lahir',
            'phone' => 'nomor telepon',
            'email' => 'email',
            'address' => 'alamat',
            'work_unit_id' => 'unit kerja',
            'position_id' => 'jabatan',
            'employment_status_id' => 'status pegawai',
            'supervisor_id' => 'atasan',
            'joined_at' => 'tanggal bergabung',
            'work_location_id' => 'lokasi absen',
            'work_shift_id' => 'shift',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_unit_id.prohibited' => 'Unit kerja hanya dapat diubah melalui mutasi.',
            'position_id.prohibited' => 'Jabatan hanya dapat diubah melalui mutasi.',
            'supervisor_id.not_in' => 'Pegawai tidak dapat menjadi atasan dirinya sendiri.',
        ];
    }
}
