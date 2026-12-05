<?php

namespace App\Http\Requests\Publication;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->route('publication') ? 'publications.update' : 'publications.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minPx = (int) config('publications.dimensions.min_px', 320);
        $maxPx = (int) config('publications.dimensions.max_px', 4096);

        return [
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(config('publications.categories')))],
            'preset_key' => ['required', Rule::in(array_keys(config('publications.presets')))],
            'width_px' => ['nullable', 'integer', "min:{$minPx}", "max:{$maxPx}"],
            'height_px' => ['nullable', 'integer', "min:{$minPx}", "max:{$maxPx}"],
            'is_template' => ['boolean'],
            'source_publication_id' => ['nullable', 'integer', 'exists:publications,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'save_new_version' => ['boolean'],
            'change_note' => ['nullable', 'string', 'max:500'],
            'design_data' => ['required', 'array'],
            'design_data.theme' => ['nullable', 'string', 'max:40'],
            'design_data.background_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design_data.header_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design_data.accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design_data.text_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design_data.eyebrow' => ['nullable', 'string', 'max:100'],
            'design_data.headline' => ['nullable', 'string', 'max:180'],
            'design_data.subheadline' => ['nullable', 'string', 'max:255'],
            'design_data.body_text' => ['nullable', 'string', 'max:2000'],
            'design_data.cta_text' => ['nullable', 'string', 'max:120'],
            'design_data.show_logo' => ['boolean'],
            'design_data.show_udd_footer' => ['boolean'],
            'design_data.include_stock_widget' => ['boolean'],
            'design_data.include_qr' => ['boolean'],
            'design_data.qr_target' => ['nullable', 'string', 'max:30'],
            'design_data.qr_url' => ['nullable', 'url:https,http', 'max:106'],
            'design_data.qr_label' => ['nullable', 'string', 'max:80'],
            'design_data.elements' => ['nullable', 'array', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul publikasi',
            'category' => 'kategori materi',
            'preset_key' => 'preset ukuran',
            'width_px' => 'lebar kanvas',
            'height_px' => 'tinggi kanvas',
            'design_data.qr_url' => 'tautan QR',
        ];
    }
}
