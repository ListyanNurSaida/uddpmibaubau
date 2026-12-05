<?php

namespace App\Http\Requests\Target;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTargetPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('targets.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period_type' => ['required', Rule::in(array_keys(config('targets.period_types')))],
            'reference_date' => ['nullable', 'date'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'period_type' => 'jenis periode',
            'reference_date' => 'tanggal acuan',
            'starts_on' => 'tanggal mulai',
            'ends_on' => 'tanggal selesai',
            'code' => 'kode periode',
            'name' => 'nama periode',
            'notes' => 'catatan',
        ];
    }
}
