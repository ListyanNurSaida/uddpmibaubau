<?php

namespace App\Http\Requests\Activity;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('activity') ? 'activities.update' : 'activities.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer', 'exists:reference_items,id'],
            'target_period_id' => ['nullable', 'integer', 'exists:target_periods,id'],
            'target_id' => ['nullable', 'integer', 'exists:targets,id'],
            'responsible_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'responsible_name' => ['nullable', 'string', 'max:150'],
            'activity_type' => ['required', Rule::in(array_keys(config('targets.activity_types')))],
            'is_donor_schedule' => ['boolean'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'location_name' => ['required', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'target_participants' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'actual_participants' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'target_bags' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'actual_bags' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'plan_summary' => ['nullable', 'string', 'max:4000'],
            'description' => ['nullable', 'string', 'max:8000'],
            'result_summary' => ['nullable', 'string', 'max:4000'],
            'evaluation_notes' => ['nullable', 'string', 'max:4000'],
            'show_on_landing' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul kegiatan',
            'category_id' => 'kategori kegiatan',
            'target_period_id' => 'periode target',
            'target_id' => 'target terkait',
            'responsible_employee_id' => 'penanggung jawab',
            'responsible_name' => 'nama penanggung jawab',
            'activity_type' => 'jenis kegiatan',
            'starts_at' => 'waktu mulai',
            'ends_at' => 'waktu selesai',
            'location_name' => 'lokasi',
            'address' => 'alamat',
            'target_participants' => 'target peserta',
            'actual_participants' => 'realisasi peserta',
            'target_bags' => 'target kantong',
            'actual_bags' => 'realisasi kantong',
            'plan_summary' => 'rencana kegiatan',
            'description' => 'deskripsi',
            'result_summary' => 'hasil kegiatan',
            'evaluation_notes' => 'catatan evaluasi',
        ];
    }
}
