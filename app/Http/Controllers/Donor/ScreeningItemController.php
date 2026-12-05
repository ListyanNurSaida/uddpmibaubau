<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\ScreeningItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan daftar pertanyaan skrining sesuai SOP. Perubahan tidak
 * memengaruhi skrining lama karena jawaban disimpan beserta salinan pertanyaannya.
 */
class ScreeningItemController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('screening-settings.view');

        return Inertia::render('settings-admin/screening-items', [
            'items' => ScreeningItem::query()->orderBy('section')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (ScreeningItem $item) => [
                    ...$item->only(['id', 'code', 'section', 'label', 'help_text', 'answer_type', 'options', 'unit', 'attention_answer', 'sop_reference', 'is_required', 'sort_order', 'is_active']),
                    'attention_below' => $item->attention_below !== null ? (float) $item->attention_below : null,
                    'attention_above' => $item->attention_above !== null ? (float) $item->attention_above : null,
                ]),
            'sections' => config('donor.screening_sections'),
            'answerTypes' => config('donor.answer_types'),
            'can' => [
                'create' => $request->user()->can('screening-settings.create'),
                'update' => $request->user()->can('screening-settings.update'),
                'delete' => $request->user()->can('screening-settings.delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('screening-settings.create');

        $item = ScreeningItem::query()->create([...$this->validated($request), 'updated_by' => $request->user()->id]);
        $this->auditLogger->log('screening_items.created', $item, newValues: $item->only(['code', 'label', 'answer_type', 'attention_answer', 'attention_below', 'attention_above', 'sop_reference']));

        return back()->with('success', 'Item skrining ditambahkan.');
    }

    public function update(Request $request, ScreeningItem $item): RedirectResponse
    {
        Gate::authorize('screening-settings.update');

        $item->fill($this->validated($request, $item));
        $item->updated_by = $request->user()->id;
        $item->save();

        if ($item->wasChanged()) {
            $this->auditLogger->logModelChange('screening_items.updated', $item);
        }

        return back()->with('success', 'Item skrining diperbarui.');
    }

    public function destroy(ScreeningItem $item): RedirectResponse
    {
        Gate::authorize('screening-settings.delete');

        $item->delete();
        $this->auditLogger->log('screening_items.deleted', $item, oldValues: $item->only(['code', 'label']));

        return back()->with('success', 'Item skrining dihapus. Riwayat skrining lama tetap menyimpan pertanyaan ini.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?ScreeningItem $item = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $type = $request->input('answer_type');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('screening_items')->ignore($item)],
            'section' => ['required', Rule::in(array_keys(config('donor.screening_sections')))],
            'label' => ['required', 'string', 'max:255'],
            'help_text' => ['nullable', 'string', 'max:255'],
            'answer_type' => ['required', Rule::in(array_keys(config('donor.answer_types')))],
            'options' => ['nullable', 'required_if:answer_type,select', 'array', 'min:2', 'max:20'],
            'options.*.value' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_\-]+$/', 'distinct'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'attention_answer' => ['nullable', 'string', 'max:50'],
            'attention_below' => ['nullable', 'numeric', 'between:-100000,100000'],
            'attention_above' => ['nullable', 'numeric', 'between:-100000,100000'],
            'sop_reference' => ['nullable', 'string', 'max:150'],
            'is_required' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ], attributes: [
            'code' => 'kode', 'section' => 'bagian', 'label' => 'pertanyaan', 'answer_type' => 'jenis jawaban', 'options' => 'pilihan jawaban',
            'attention_answer' => 'jawaban perlu perhatian', 'attention_below' => 'batas bawah', 'attention_above' => 'batas atas', 'sop_reference' => 'rujukan SOP',
        ]);

        $options = $type === 'select'
            ? collect($validated['options'] ?? [])->mapWithKeys(fn (array $option) => [$option['value'] => $option['label']])->all()
            : null;

        $allowedAttention = match ($type) {
            'yes_no' => ['yes', 'no'],
            'select' => array_keys($options ?? []),
            default => [],
        };

        if (isset($validated['attention_below'], $validated['attention_above']) && (float) $validated['attention_below'] > (float) $validated['attention_above']) {
            throw ValidationException::withMessages(['attention_above' => 'Batas atas tidak boleh lebih kecil dari batas bawah.']);
        }

        if (filled($validated['attention_answer'] ?? null) && ! in_array($validated['attention_answer'], $allowedAttention, true)) {
            throw ValidationException::withMessages(['attention_answer' => 'Jawaban perlu perhatian harus salah satu pilihan jawaban.']);
        }

        return [
            ...collect($validated)->except('options')->all(),
            'options' => $options,
            'unit' => $type === 'number' ? ($validated['unit'] ?? null) : null,
            'attention_answer' => in_array($type, ['yes_no', 'select'], true) ? ($validated['attention_answer'] ?? null) : null,
            'attention_below' => $type === 'number' ? ($validated['attention_below'] ?? null) : null,
            'attention_above' => $type === 'number' ? ($validated['attention_above'] ?? null) : null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_required' => (bool) ($validated['is_required'] ?? true),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];
    }
}
