<?php

namespace App\Http\Requests\Settings;

use App\Models\Hospital;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HospitalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('hospital') instanceof Hospital ? 'hospitals.update' : 'hospitals.create');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $phone = ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'];

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-]+$/', Rule::unique('hospitals')->ignore($this->route('hospital'))],
            'name' => ['required', 'string', 'max:200', Rule::unique('hospitals')->ignore($this->route('hospital'))->whereNull('deleted_at')],
            'facility_type' => ['required', Rule::in(array_keys(Hospital::FACILITY_TYPES))],
            'class' => ['nullable', 'string', 'max:10'],
            'ownership' => ['nullable', Rule::in(array_keys(Hospital::OWNERSHIPS))],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'phone' => $phone,
            'email' => ['nullable', 'email', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'contact_phone' => $phone,
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'kode', 'name' => 'nama', 'facility_type' => 'jenis fasilitas', 'class' => 'kelas', 'ownership' => 'kepemilikan',
            'address' => 'alamat', 'city' => 'kota', 'province' => 'provinsi', 'phone' => 'telepon', 'contact_person' => 'narahubung',
            'contact_phone' => 'telepon narahubung', 'notes' => 'catatan',
        ];
    }
}
