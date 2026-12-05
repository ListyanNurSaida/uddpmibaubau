<?php

namespace App\Http\Controllers\Laboratory;

use App\Http\Controllers\Controller;
use App\Models\LabParameter;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Konfigurasi parameter uji laboratorium sesuai SOP. Tidak ada nilai bawaan.
 */
class LabParameterController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('lab-settings.view');

        return Inertia::render('settings-admin/lab-parameters', [
            'parameters' => LabParameter::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (LabParameter $parameter) => [
                    ...$parameter->only(['id', 'code', 'name', 'method', 'result_type', 'options', 'pass_values', 'unit', 'required_for_release', 'sop_reference', 'sort_order', 'is_active']),
                    'pass_min' => $parameter->pass_min !== null ? (float) $parameter->pass_min : null,
                    'pass_max' => $parameter->pass_max !== null ? (float) $parameter->pass_max : null,
                ]),
            'resultTypes' => config('stock.lab_result_types'),
            'can' => [
                'create' => $request->user()->can('lab-settings.create'),
                'update' => $request->user()->can('lab-settings.update'),
                'delete' => $request->user()->can('lab-settings.delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('lab-settings.create');
        $parameter = LabParameter::query()->create($this->validated($request));
        $this->auditLogger->log('lab_parameters.created', $parameter, newValues: $parameter->only(['code', 'name', 'result_type', 'pass_values', 'pass_min', 'pass_max', 'required_for_release', 'sop_reference']));

        return back()->with('success', 'Parameter laboratorium ditambahkan.');
    }

    public function update(Request $request, LabParameter $parameter): RedirectResponse
    {
        Gate::authorize('lab-settings.update');
        $parameter->update($this->validated($request, $parameter));

        if ($parameter->wasChanged()) {
            $this->auditLogger->logModelChange('lab_parameters.updated', $parameter);
        }

        return back()->with('success', 'Parameter laboratorium diperbarui. Hasil lama tetap memakai definisi saat diperiksa.');
    }

    public function destroy(LabParameter $parameter): RedirectResponse
    {
        Gate::authorize('lab-settings.delete');
        $parameter->delete();
        $this->auditLogger->log('lab_parameters.deleted', $parameter, oldValues: $parameter->only(['code', 'name']));

        return back()->with('success', 'Parameter dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?LabParameter $parameter = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $type = $request->input('result_type');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('lab_parameters')->ignore($parameter)],
            'name' => ['required', 'string', 'max:150'],
            'method' => ['nullable', 'string', 'max:150'],
            'result_type' => ['required', Rule::in(array_keys(config('stock.lab_result_types')))],
            'options' => ['nullable', 'required_if:result_type,select', 'array', 'min:2', 'max:10'],
            'options.*.value' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_\-]+$/', 'distinct'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'pass_values' => ['nullable', 'array'],
            'pass_values.*' => ['string'],
            'pass_min' => ['nullable', 'numeric'],
            'pass_max' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:20'],
            'required_for_release' => ['boolean'],
            'sop_reference' => ['nullable', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ], attributes: ['code' => 'kode', 'name' => 'nama', 'result_type' => 'jenis hasil', 'options' => 'pilihan hasil', 'pass_values' => 'hasil memenuhi syarat', 'sop_reference' => 'rujukan SOP']);

        $options = $type === 'select' ? collect($validated['options'] ?? [])->mapWithKeys(fn (array $option) => [$option['value'] => $option['label']])->all() : null;
        $passValues = $type === 'select' ? array_values(array_intersect($validated['pass_values'] ?? [], array_keys($options ?? []))) : null;
        $required = (bool) ($validated['required_for_release'] ?? true);

        if ($required && $type === 'text') {
            throw ValidationException::withMessages(['required_for_release' => 'Parameter teks tidak dapat dinilai otomatis sehingga tidak dapat menjadi syarat rilis.']);
        }

        if ($required && $type === 'select' && $passValues === []) {
            throw ValidationException::withMessages(['pass_values' => 'Pilih minimal satu hasil yang memenuhi syarat rilis sesuai SOP.']);
        }

        if ($required && $type === 'number' && ! isset($validated['pass_min']) && ! isset($validated['pass_max'])) {
            throw ValidationException::withMessages(['pass_min' => 'Isi batas nilai yang memenuhi syarat sesuai SOP.']);
        }

        if (isset($validated['pass_min'], $validated['pass_max']) && (float) $validated['pass_min'] > (float) $validated['pass_max']) {
            throw ValidationException::withMessages(['pass_max' => 'Batas atas tidak boleh lebih kecil dari batas bawah.']);
        }

        return [
            ...collect($validated)->except(['options', 'pass_values'])->all(),
            'options' => $options,
            'pass_values' => $passValues,
            'pass_min' => $type === 'number' ? ($validated['pass_min'] ?? null) : null,
            'pass_max' => $type === 'number' ? ($validated['pass_max'] ?? null) : null,
            'unit' => $type === 'number' ? ($validated['unit'] ?? null) : null,
            'required_for_release' => $required,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }
}
