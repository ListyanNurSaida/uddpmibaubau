<?php

namespace App\Http\Requests\Donor;

use App\Models\Donor;
use App\Models\ReferenceItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DonorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('donor') ? 'donors.update' : 'donors.create');
    }

    protected function prepareForValidation(): void
    {
        $identity = strtoupper((string) preg_replace('/\s+/', '', (string) $this->input('identity_number')));

        $this->merge([
            'identity_number' => $identity === '' ? null : $identity,
            'identity_type' => $identity === '' ? null : $this->input('identity_type'),
            'name' => is_string($this->input('name')) ? trim((string) preg_replace('/\s+/', ' ', $this->input('name'))) : $this->input('name'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Donor|null $donor */
        $donor = $this->route('donor');

        return [
            'identity_type' => ['nullable', 'required_with:identity_number', Rule::in(array_keys(config('donor.identity_types')))],
            'identity_number' => [
                'nullable', 'string', 'max:40', 'regex:/^[A-Z0-9\-]+$/',
                Rule::when($this->input('identity_type') === 'nik', ['digits:16']),
                Rule::unique('donors')->where('identity_type', $this->input('identity_type'))->ignore($donor),
            ],
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'blood_group' => ['nullable', Rule::in(ReferenceItem::query()->ofType('blood-groups')->pluck('code'))],
            'rhesus' => ['nullable', Rule::in(ReferenceItem::query()->ofType('rhesus')->pluck('code'))],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'default_category' => ['required', Rule::in(array_keys(config('donor.categories')))],
            'contact_consent' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            'confirm_not_duplicate' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'identity_type' => 'jenis identitas', 'identity_number' => 'nomor identitas', 'name' => 'nama', 'gender' => 'jenis kelamin',
            'birth_place' => 'tempat lahir', 'birth_date' => 'tanggal lahir', 'blood_group' => 'golongan darah', 'phone' => 'telepon',
            'address' => 'alamat', 'city' => 'kota', 'occupation' => 'pekerjaan', 'default_category' => 'kategori donor', 'notes' => 'catatan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identity_number.unique' => 'Nomor identitas ini sudah terdaftar pada pendonor lain. Cari pendonor tersebut alih-alih membuat data baru.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function donorData(): array
    {
        return collect($this->validated())->except('confirm_not_duplicate')->all();
    }
}
