<?php

namespace App\Http\Requests\Target;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('target') ? 'targets.update' : 'targets.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isUpdate = $this->route('target') !== null;

        return [
            'target_period_id' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'exists:target_periods,id'],
            'metric_key' => [$isUpdate ? 'sometimes' : 'required', Rule::in(array_keys(config('targets.metrics')))],
            'title' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:30'],
            'comparison_mode' => ['required', Rule::in(array_keys(config('targets.comparison_modes')))],
            'target_value' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'scope_blood_group' => ['nullable', Rule::in(config('stock.abo', ['A', 'B', 'AB', 'O']))],
            'scope_rhesus' => ['nullable', Rule::in(['POS', 'NEG'])],
            'scope_location' => ['nullable', 'string', 'max:150'],
            'scope_work_unit_id' => ['nullable', 'integer', 'exists:work_units,id'],
            'scope_category_id' => ['nullable', 'integer', 'exists:reference_items,id'],
            'definition_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'target_period_id' => 'periode target',
            'metric_key' => 'indikator',
            'title' => 'judul target',
            'unit' => 'satuan',
            'comparison_mode' => 'mode evaluasi',
            'target_value' => 'nilai target',
            'scope_blood_group' => 'golongan darah',
            'scope_rhesus' => 'rhesus',
            'scope_location' => 'lokasi/unit',
            'scope_work_unit_id' => 'unit kerja',
            'scope_category_id' => 'kategori kegiatan',
            'definition_note' => 'catatan definisi',
        ];
    }
}
