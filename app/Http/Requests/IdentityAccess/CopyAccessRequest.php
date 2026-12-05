<?php

namespace App\Http\Requests\IdentityAccess;

use App\Services\Access\AccessCopier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CopyAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('access.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sourceTable = $this->input('source_type') === 'role' ? 'roles' : 'users';

        return [
            'source_type' => ['required', Rule::in(['user', 'role'])],
            'source_id' => ['required', 'integer', Rule::exists($sourceTable, 'id')],
            'target_ids' => ['required', 'array', 'min:1', 'max:200'],
            'target_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id'), Rule::notIn($this->input('source_type') === 'user' ? [(int) $this->input('source_id')] : [])],
            'mode' => ['required', Rule::in([AccessCopier::MODE_REPLACE, AccessCopier::MODE_MERGE])],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'source_type' => 'jenis sumber',
            'source_id' => 'sumber hak akses',
            'target_ids' => 'pegawai tujuan',
            'target_ids.*' => 'pegawai tujuan',
            'mode' => 'mode salin',
            'reason' => 'alasan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['target_ids.*.not_in' => 'Pegawai sumber tidak boleh menjadi tujuan.'];
    }
}
