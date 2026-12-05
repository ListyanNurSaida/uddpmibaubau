<?php

namespace App\Http\Requests\Employee;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeMutationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('employee-mutations.create');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'work_unit_id' => ['required', Rule::exists('work_units', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'position_id' => ['required', Rule::exists('positions', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'effective_date' => ['required', 'date'],
            'decree_number' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'work_unit_id' => 'unit kerja baru',
            'position_id' => 'jabatan baru',
            'effective_date' => 'tanggal efektif',
            'decree_number' => 'nomor SK',
            'reason' => 'alasan',
        ];
    }
}
