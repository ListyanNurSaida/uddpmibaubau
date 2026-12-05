<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->route('announcement') ? 'stock-announcements.update' : 'stock-announcements.create';

        return $this->user()?->can($ability) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'blood_groups' => ['required', 'array', 'min:1'],
            'blood_groups.*' => ['required', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O', 'A', 'B', 'AB'])],
            'component_type_ids' => ['nullable', 'array'],
            'component_type_ids.*' => ['integer', Rule::exists('reference_items', 'id')->where('type', 'blood-components')],
            'target_bags' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'message' => ['required', 'string', 'max:2000'],
            'voluntary_call' => ['required', 'string', 'max:1000'],
            'location' => ['required', 'string', 'max:255'],
            'include_schedules' => ['boolean'],
            'schedule_ids' => ['nullable', 'array'],
            'schedule_ids.*' => ['integer', Rule::exists('activities', 'id')],
            'official_contact_label' => ['nullable', 'string', 'max:150'],
            'official_contact_phone' => ['nullable', 'string', 'max:40'],
            'official_contact_whatsapp' => ['nullable', 'string', 'max:40'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'auto_deactivate_when_fulfilled' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul pengumuman',
            'blood_groups' => 'golongan darah target',
            'component_type_ids' => 'komponen darah',
            'target_bags' => 'target minimal kantong',
            'message' => 'isi pengumuman',
            'voluntary_call' => 'ajakan donor sukarela',
            'location' => 'lokasi donor / UDD',
            'starts_at' => 'tanggal mulai tayang',
            'ends_at' => 'tanggal selesai tayang',
        ];
    }
}
