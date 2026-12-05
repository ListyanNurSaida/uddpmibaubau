<?php

namespace App\Http\Requests\Collection;

use App\Models\ReferenceItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreObservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('donation-reactions.create');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->boolean('has_reaction')) {
            $this->merge([
                'reactions' => null,
                'other_reaction' => null,
                'onset' => null,
                'severity' => null,
                'actions_taken' => null,
                'outcome' => null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $now = Carbon::now()->addMinutes(5)->toDateTimeString();

        return [
            'observed_at' => ['nullable', 'date', "before_or_equal:{$now}"],
            'has_reaction' => ['required', 'boolean'],
            'reactions' => ['nullable', 'required_if:has_reaction,true', 'array', 'min:1'],
            'reactions.*' => [Rule::in(ReferenceItem::query()->ofType('donor-reactions')->pluck('code'))],
            'other_reaction' => ['nullable', 'string', 'max:255'],
            'onset' => ['nullable', 'required_if:has_reaction,true', Rule::in(array_keys(config('donor.reaction_onsets')))],
            'severity' => ['nullable', 'required_if:has_reaction,true', Rule::in(array_keys(config('donor.reaction_severities')))],
            'actions_taken' => ['nullable', 'required_if:has_reaction,true', 'string', 'max:1000'],
            'outcome' => ['nullable', 'required_if:has_reaction,true', Rule::in(array_keys(config('donor.reaction_outcomes')))],
            'follow_up' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reactions' => 'jenis reaksi', 'onset' => 'waktu munculnya reaksi', 'severity' => 'tingkat keparahan',
            'actions_taken' => 'tindakan', 'outcome' => 'kondisi akhir', 'follow_up' => 'tindak lanjut', 'observed_at' => 'waktu observasi',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->boolean('has_reaction') && in_array('OTHER', (array) $this->input('reactions'), true) && blank($this->input('other_reaction'))) {
                $validator->errors()->add('other_reaction', 'Jelaskan reaksi "Lainnya".');
            }
        });
    }
}
