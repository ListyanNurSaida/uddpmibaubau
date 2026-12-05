<?php

namespace App\Http\Requests\Employee;

use App\Support\EmployeeMasterType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeMasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->isMethod('post') ? 'employee-masters.create' : 'employee-masters.update');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $table = EmployeeMasterType::from((string) $this->route('type'))->table();
        $record = $this->route('id');

        return [
            'code' => ['nullable', 'string', 'max:30', Rule::unique($table)->ignore($record)],
            'name' => ['required', 'string', 'max:150', Rule::unique($table)->ignore($record)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['code' => 'kode', 'name' => 'nama', 'description' => 'keterangan'];
    }
}
