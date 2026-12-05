<?php

namespace App\Http\Requests\Donor;

use App\Models\ReferenceItem;
use App\Models\ScreeningItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScreeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('donor-screenings.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'category' => ['required', Rule::in(array_keys(config('donor.categories')))],
            'hospital_id' => ['nullable', 'required_if:category,replacement', Rule::exists('hospitals', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'replacement_reference' => ['nullable', 'string', 'max:100'],
            'location_type' => ['required', Rule::in(array_keys(config('donor.location_types')))],
            'location_name' => ['nullable', 'required_unless:location_type,in_house', 'string', 'max:150'],
            'decision' => ['required', Rule::in(array_keys(config('donor.decisions')))],
            'deferral_reason_code' => ['nullable', Rule::in(ReferenceItem::query()->ofType('deferral-reasons')->active()->pluck('code'))],
            'decision_reason' => ['nullable', 'required_unless:decision,eligible', 'string', 'max:1000'],
            'deferred_until' => ['nullable', 'required_if:decision,temporarily_deferred', 'date', 'after:today'],
            'follow_up' => ['nullable', 'required_unless:decision,eligible', 'string', 'max:500'],
            'deferral_acknowledged' => ['boolean'],
            'answers' => ['array'],
        ];

        foreach (ScreeningItem::query()->where('is_active', true)->get() as $item) {
            $key = "answers.{$item->id}";
            $base = [$item->is_required ? 'required' : 'nullable'];

            $rules[$key] = match ($item->answer_type) {
                'yes_no' => [...$base, Rule::in(['yes', 'no'])],
                'number' => [...$base, 'numeric', 'between:-100000,100000'],
                'select' => [...$base, Rule::in(array_keys($item->options ?? []))],
                default => [...$base, 'string', 'max:500'],
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'category' => 'kategori donor', 'hospital_id' => 'rumah sakit', 'replacement_reference' => 'nomor permintaan',
            'location_type' => 'lokasi', 'location_name' => 'nama lokasi/kegiatan', 'decision' => 'keputusan',
            'decision_reason' => 'alasan keputusan', 'deferred_until' => 'tanggal akhir penangguhan', 'follow_up' => 'tindak lanjut',
        ];

        foreach (ScreeningItem::query()->where('is_active', true)->get(['id', 'label']) as $item) {
            $attributes["answers.{$item->id}"] = '"'.$item->label.'"';
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hospital_id.required_if' => 'Donor pengganti wajib mencantumkan rumah sakit peminta.',
            'decision_reason.required_unless' => 'Alasan wajib diisi untuk penangguhan atau ketidaklayakan.',
            'follow_up.required_unless' => 'Tindak lanjut wajib diisi untuk penangguhan atau ketidaklayakan.',
            'deferred_until.required_if' => 'Tanggal akhir penangguhan wajib diisi untuk penangguhan sementara.',
        ];
    }
}
