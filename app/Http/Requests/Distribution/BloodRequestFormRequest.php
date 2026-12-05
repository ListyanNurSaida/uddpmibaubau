<?php

namespace App\Http\Requests\Distribution;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi permintaan darah untuk tiga sumber: internal, portal RS, publik.
 * Otorisasi dilakukan di controller masing-masing.
 */
class BloodRequestFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function source(): string
    {
        return match (true) {
            $this->routeIs('portal.*') => 'portal',
            $this->routeIs('public.*') => 'public',
            default => 'internal',
        };
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // Baris kosong (formulir publik menyediakan beberapa baris tetap) diabaikan.
            'items' => collect((array) $this->input('items'))->filter(fn ($item) => is_array($item) && filled($item['component_type_id'] ?? null))->map(fn ($item) => [
                ...(array) $item,
                'abo' => ($item['abo'] ?? '') === '' ? null : $item['abo'],
                'rh' => ($item['rh'] ?? '') === '' ? null : $item['rh'],
            ])->values()->all(),
            'patient_initials' => is_string($this->input('patient_initials')) ? strtoupper(trim($this->input('patient_initials'))) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $source = $this->source();
        $hospitalRule = Rule::exists('hospitals', 'id')->where('is_active', true)->whereNull('deleted_at');

        return [
            'hospital_id' => match ($source) {
                'portal' => ['prohibited'],
                'public' => ['nullable', 'required_without:hospital_name', $hospitalRule],
                default => ['required', $hospitalRule],
            },
            'hospital_name' => $source === 'public' ? ['nullable', 'required_without:hospital_id', 'string', 'max:200'] : ['prohibited'],
            'patient_reference' => [$source === 'public' ? 'nullable' : 'required', 'string', 'max:60'],
            'patient_initials' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z.\s]+$/'],
            'patient_gender' => ['nullable', Rule::in(['L', 'P'])],
            'patient_abo' => ['nullable', Rule::in(config('stock.abo'))],
            'patient_rh' => ['nullable', Rule::in(array_keys(config('stock.rh')))],
            'ward' => ['nullable', 'string', 'max:100'],
            'indication' => ['nullable', 'string', 'max:1000'],
            'urgency' => ['required', Rule::in(array_keys(config('stock.urgencies')))],
            'needed_at' => ['nullable', 'date', 'after:-1 day'],
            'requester_name' => ['required', 'string', 'max:150'],
            'requester_relation' => [$source === 'public' ? 'required' : 'nullable', 'string', 'max:60'],
            'requester_phone' => [$source === 'internal' ? 'nullable' : 'required', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{8,}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.component_type_id' => ['required', 'distinct:strict', Rule::exists('reference_items', 'id')->where('type', 'blood-components')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.abo' => ['nullable', Rule::in(config('stock.abo'))],
            'items.*.rh' => ['nullable', 'required_with:items.*.abo', Rule::in(array_keys(config('stock.rh')))],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.($source === 'public' ? 10 : 50)],
            'attachments' => ['array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'consent' => $source === 'public' ? ['accepted'] : ['nullable'],
            'website' => ['prohibited'], // honeypot formulir publik
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'hospital_id' => 'rumah sakit', 'hospital_name' => 'nama rumah sakit', 'patient_reference' => 'nomor rekam medis/registrasi RS',
            'patient_initials' => 'inisial pasien', 'urgency' => 'urgensi', 'needed_at' => 'waktu dibutuhkan', 'requester_name' => 'nama pemohon',
            'requester_relation' => 'hubungan dengan pasien', 'requester_phone' => 'nomor telepon', 'items' => 'daftar kebutuhan',
            'items.*.component_type_id' => 'komponen', 'items.*.quantity' => 'jumlah', 'items.*.rh' => 'rhesus', 'attachments.*' => 'dokumen pendukung',
            'consent' => 'persetujuan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.accepted' => 'Centang persetujuan pemrosesan data dan pernyataan bahwa pengajuan bukan jaminan ketersediaan.',
            'items.*.component_type_id.distinct' => 'Komponen yang sama cukup ditulis satu kali.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function requestData(): array
    {
        return collect($this->validated())->except(['attachments', 'consent', 'website'])->all();
    }
}
