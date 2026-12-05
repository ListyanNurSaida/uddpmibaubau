<?php

namespace App\Http\Requests\Collection;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('donations.create');
    }

    protected function prepareForValidation(): void
    {
        $bag = strtoupper(trim((string) $this->input('bag_number')));

        $this->merge(['bag_number' => $bag === '' ? null : $bag]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $now = Carbon::now()->addMinutes(5)->toDateTimeString();

        return [
            'bag_number' => ['nullable', 'string', 'min:4', 'max:30', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('donations', 'bag_number')],
            'bag_type_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'bag-types')->where('is_active', true)->whereNull('deleted_at')],
            'status' => ['required', Rule::in(['completed', 'incomplete'])],
            'incomplete_reason' => ['nullable', 'required_if:status,incomplete', 'string', 'max:500'],
            'volume_ml' => ['nullable', 'required_if:status,completed', 'integer', 'min:1', 'max:1000'],
            'started_at' => ['required', 'date', "before_or_equal:{$now}"],
            'ended_at' => ['nullable', 'required_if:status,completed', 'date', 'after_or_equal:started_at', "before_or_equal:{$now}"],
            'location_type' => ['required', Rule::in(array_keys(config('donor.location_types')))],
            'location_name' => ['nullable', 'required_unless:location_type,in_house', 'string', 'max:150'],
            'collector_id' => ['required', Rule::exists('employees', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'bag_number' => 'nomor kantong', 'bag_type_id' => 'jenis kantong', 'volume_ml' => 'volume', 'started_at' => 'waktu mulai',
            'ended_at' => 'waktu selesai', 'incomplete_reason' => 'alasan tidak tuntas', 'location_type' => 'lokasi',
            'location_name' => 'nama lokasi/kegiatan', 'collector_id' => 'petugas pengambil', 'notes' => 'catatan',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function donationData(): array
    {
        $data = $this->validated();
        $data['started_at'] = Carbon::parse($data['started_at']);
        $data['ended_at'] = isset($data['ended_at']) ? Carbon::parse($data['ended_at']) : null;

        return $data;
    }
}
