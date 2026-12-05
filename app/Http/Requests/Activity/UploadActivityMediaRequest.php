<?php

namespace App\Http\Requests\Activity;

use Illuminate\Foundation\Http\FormRequest;

class UploadActivityMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('activities.update') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = (int) config('targets.media.max_kb', 4096);
        $mimes = (string) config('targets.media.mimes', 'jpg,jpeg,png,webp');

        return [
            'files' => ['required', 'array', 'min:1', 'max:12'],
            'files.*' => ['required', 'file', "mimes:{$mimes}", "max:{$maxKb}"],
            'caption' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'publication_approved' => ['boolean'],
            'consent_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'files' => 'foto kegiatan',
            'files.*' => 'file foto',
            'caption' => 'caption',
            'description' => 'keterangan',
            'consent_note' => 'catatan persetujuan publikasi',
        ];
    }
}
