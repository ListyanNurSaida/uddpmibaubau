<?php

namespace App\Services\MasterData;

use App\Models\ReferenceItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membaca katalog tipe master data dari config/master-data.php
 * beserta opsi dropdown dinamis (mendukung tambah, ubah, dan nonaktifkan bila sudah terpakai).
 */
class MasterDataCatalog
{
    /**
     * @return array<string, array{label: string, group: string, fields: array<string, array<string, mixed>>, seed?: list<array{code: string, name: string}>}>
     */
    public function types(): array
    {
        return config('master-data', []);
    }

    public function exists(string $type): bool
    {
        return array_key_exists($type, $this->types());
    }

    /**
     * @return array{label: string, group: string, fields: array<string, array<string, mixed>>}
     */
    public function type(string $type): array
    {
        $definition = $this->types()[$type] ?? abort(404);

        foreach ($definition['fields'] as $key => $field) {
            if (($field['type'] ?? null) === 'select') {
                $entries = $this->optionEntries($type, $key, (array) ($field['options'] ?? []));
                $definition['fields'][$key]['options'] = collect($entries)
                    ->filter(fn (array $entry) => $entry['active'])
                    ->map(fn (array $entry) => $entry['label'])
                    ->all();
                $definition['fields'][$key]['option_labels'] = collect($entries)
                    ->map(fn (array $entry) => $entry['label'])
                    ->all();
            }
        }

        return $definition;
    }

    public function isManageableSelect(string $type, string $field): bool
    {
        $definition = $this->types()[$type] ?? null;
        $fieldDef = $definition['fields'][$field] ?? null;

        return is_array($fieldDef)
            && ($fieldDef['type'] ?? null) === 'select'
            && ! empty($fieldDef['manageable_options']);
    }

    /**
     * Tambah pilihan baru (atau aktifkan kembali bila sebelumnya dinonaktifkan).
     *
     * @return array{key: string, label: string}
     */
    public function addFieldOption(string $type, string $field, string $label, ?User $actor = null): array
    {
        $clean = trim($label);
        $defaultOptions = (array) ($this->types()[$type]['fields'][$field]['options'] ?? []);
        $entries = $this->optionEntries($type, $field, $defaultOptions);

        foreach ($entries as $existingKey => $entry) {
            if (mb_strtolower($entry['label']) === mb_strtolower($clean)) {
                if ($entry['active']) {
                    throw ValidationException::withMessages(['label' => "Pilihan \"{$clean}\" sudah tersedia."]);
                }

                $entries[$existingKey] = ['label' => $clean, 'active' => true];
                $this->saveOptionEntries($type, $field, $entries, $actor);

                return ['key' => $existingKey, 'label' => $clean];
            }
        }

        $baseKey = Str::slug($clean, '_');
        if ($baseKey === '') {
            $baseKey = 'opsi';
        }
        $key = $baseKey;
        $suffix = 2;
        while (array_key_exists($key, $entries)) {
            $key = "{$baseKey}_{$suffix}";
            $suffix++;
        }

        $entries[$key] = ['label' => $clean, 'active' => true];
        $this->saveOptionEntries($type, $field, $entries, $actor);

        return ['key' => $key, 'label' => $clean];
    }

    public function updateFieldOption(string $type, string $field, string $optionKey, string $label, ?User $actor = null): string
    {
        $clean = trim($label);
        $defaultOptions = (array) ($this->types()[$type]['fields'][$field]['options'] ?? []);
        $entries = $this->optionEntries($type, $field, $defaultOptions);
        abort_unless(array_key_exists($optionKey, $entries), 404);

        foreach ($entries as $k => $entry) {
            if ($k !== $optionKey && mb_strtolower($entry['label']) === mb_strtolower($clean)) {
                throw ValidationException::withMessages(['label' => "Pilihan \"{$clean}\" sudah tersedia."]);
            }
        }

        $entries[$optionKey]['label'] = $clean;
        $this->saveOptionEntries($type, $field, $entries, $actor);

        return $clean;
    }

    /**
     * Hapus pilihan yang belum pernah dipakai, atau nonaktifkan (sembunyikan dari dropdown)
     * jika sudah digunakan pada tabel master terkait agar riwayat data tetap terbaca.
     *
     * @return array{label: string, deactivated: bool}
     */
    public function deleteFieldOption(string $type, string $field, string $optionKey, ?User $actor = null): array
    {
        $defaultOptions = (array) ($this->types()[$type]['fields'][$field]['options'] ?? []);
        $entries = $this->optionEntries($type, $field, $defaultOptions);
        abort_unless(array_key_exists($optionKey, $entries) && $entries[$optionKey]['active'], 404);

        $activeCount = collect($entries)->where('active', true)->count();
        if ($activeCount <= 1) {
            throw ValidationException::withMessages([
                'option' => 'Minimal harus tersisa 1 pilihan aktif pada daftar ini.',
            ]);
        }

        $inUse = ReferenceItem::withTrashed()
            ->ofType($type)
            ->get(['id', 'attributes'])
            ->contains(fn (ReferenceItem $item) => ($item->attributes[$field] ?? null) === $optionKey);

        $label = $entries[$optionKey]['label'];

        if ($inUse) {
            $entries[$optionKey]['active'] = false;
            $this->saveOptionEntries($type, $field, $entries, $actor);

            return ['label' => $label, 'deactivated' => true];
        }

        unset($entries[$optionKey]);
        $this->saveOptionEntries($type, $field, $entries, $actor);

        return ['label' => $label, 'deactivated' => false];
    }

    /**
     * Aturan validasi untuk satu tipe, termasuk atribut tambahannya.
     *
     * @return array<string, mixed>
     */
    public function rules(string $type, ?ReferenceItem $item = null): array
    {
        $rules = [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-]+$/', Rule::unique('reference_items')->where('type', $type)->ignore($item)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
            'attributes' => ['array'],
        ];

        foreach ($this->type($type)['fields'] as $key => $field) {
            if ($field['type'] === 'select') {
                $allowed = array_keys($field['options']);
                $currentValue = $item?->attributes[$key] ?? null;
                if (is_string($currentValue) && $currentValue !== '' && array_key_exists($currentValue, $field['option_labels'] ?? [])) {
                    $allowed[] = $currentValue;
                }
                $rules["attributes.{$key}"] = ['nullable', Rule::in(array_values(array_unique($allowed)))];
            } elseif ($field['type'] === 'number') {
                $rules["attributes.{$key}"] = ['nullable', 'numeric', 'min:'.($field['min'] ?? -PHP_INT_MAX), 'max:'.($field['max'] ?? PHP_INT_MAX)];
            } else {
                $rules["attributes.{$key}"] = ['nullable', 'string', 'max:150'];
            }

            if (isset($field['not_above'])) {
                $other = $field['not_above'];
                $rules["attributes.{$key}"][] = function (string $attribute, mixed $value, \Closure $fail) use ($other): void {
                    $max = request()->input("attributes.{$other}");

                    if (is_numeric($value) && is_numeric($max) && $value > $max) {
                        $fail('Nilai minimum tidak boleh lebih besar dari nilai maksimum.');
                    }
                };
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributeNames(string $type): array
    {
        return collect($this->type($type)['fields'])
            ->mapWithKeys(fn (array $field, string $key) => ["attributes.{$key}" => strtolower($field['label'])])
            ->merge(['code' => 'kode', 'name' => 'nama', 'description' => 'keterangan', 'sort_order' => 'urutan'])
            ->all();
    }

    /**
     * Buat data bawaan yang belum ada (aman dijalankan berulang).
     */
    public function seed(): int
    {
        $created = 0;

        foreach ($this->types() as $type => $definition) {
            foreach ($definition['seed'] ?? [] as $index => $item) {
                $record = ReferenceItem::withTrashed()->firstOrCreate(
                    ['type' => $type, 'code' => $item['code']],
                    ['name' => $item['name'], 'sort_order' => $index + 1, 'is_system' => true],
                );

                $created += $record->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $created;
    }

    /**
     * @param  array<string, string>  $defaultOptions
     * @return array<string, array{label: string, active: bool}>
     */
    private function optionEntries(string $type, string $field, array $defaultOptions): array
    {
        $fallback = collect($defaultOptions)
            ->mapWithKeys(fn (string $label, string $key) => [$key => ['label' => $label, 'active' => true]])
            ->all();

        if (! Schema::hasTable('settings')) {
            return $fallback;
        }

        $stored = Setting::query()->where('key', $this->optionsSettingKey($type, $field))->value('value');
        if (! is_array($stored) || $stored === []) {
            return $fallback;
        }

        $normalized = [];
        foreach ($stored as $key => $entry) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            if (is_string($entry) && trim($entry) !== '') {
                $normalized[$key] = ['label' => trim($entry), 'active' => true];
            } elseif (is_array($entry) && is_string($entry['label'] ?? null) && trim($entry['label']) !== '') {
                $normalized[$key] = [
                    'label' => trim($entry['label']),
                    'active' => (bool) ($entry['active'] ?? true),
                ];
            }
        }

        return $normalized !== [] ? $normalized : $fallback;
    }

    private function optionsSettingKey(string $type, string $field): string
    {
        return "master_data.options.{$type}.{$field}";
    }

    /**
     * @param  array<string, array{label: string, active: bool}>  $entries
     */
    private function saveOptionEntries(string $type, string $field, array $entries, ?User $actor = null): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $this->optionsSettingKey($type, $field)],
            ['value' => $entries, 'updated_by' => $actor?->id],
        );
    }
}
