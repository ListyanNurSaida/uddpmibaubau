<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\LetterNumberService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LetterSettingController extends Controller
{
    public function index(Request $request, LetterNumberService $numbers): Response
    {
        Gate::authorize('letter-settings.view');
        $categories = ReferenceItem::query()->ofType('letter-categories')->orderBy('sort_order')->orderBy('name')->get();

        return Inertia::render('settings-admin/letters', [
            'settings' => collect(config('udd.letters'))->only(['outgoing_format', 'outgoing_reset', 'incoming_format', 'incoming_reset', 'reminder_days'])->all(),
            'categories' => $categories->map(fn (ReferenceItem $item) => [
                'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'is_active' => $item->is_active,
                'classification_code' => $item->attributes['classification_code'] ?? null,
                'number_format' => $item->attributes['number_format'] ?? null,
                'restricted' => ($item->attributes['restricted'] ?? 'no') === 'yes',
                'preview' => $numbers->previewOutgoing($item),
            ]),
            'resetOptions' => config('letters.reset_options'),
            'uddCode' => config('udd.code'),
            'defaultsAvailable' => collect(config('letters.default_categories'))->pluck('code')->diff($categories->pluck('code'))->count(),
            'can' => ['update' => $request->user()->can('letter-settings.update'), 'manageCategories' => $request->user()->can('master-data.create')],
        ]);
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize('letter-settings.update');
        $formatRule = fn (string $attribute, mixed $value, \Closure $fail) => LetterNumberService::validFormat($value) ? null : $fail('Pola wajib memuat {SEQ:n} (mis. {SEQ:3}) dan maksimal 100 karakter.');

        $validated = $request->validate([
            'outgoing_format' => ['required', 'string', $formatRule],
            'outgoing_reset' => ['required', Rule::in(array_keys(config('letters.reset_options')))],
            'incoming_format' => ['required', 'string', $formatRule],
            'incoming_reset' => ['required', Rule::in(['year', 'month', 'never'])],
            'reminder_days' => ['required', 'integer', 'min:0', 'max:14'],
        ], attributes: ['outgoing_format' => 'pola nomor surat keluar', 'incoming_format' => 'pola nomor agenda']);

        $settings->setMany(collect($validated)->mapWithKeys(fn ($value, string $key) => ["udd.letters.{$key}" => $value])->all(), $request->user(), 'settings.letters_updated');

        return back()->with('success', 'Pengaturan persuratan disimpan. Berlaku untuk nomor yang diterbitkan berikutnya.');
    }

    /**
     * Muat daftar keperluan surat bawaan (PRD 9.4) yang belum ada.
     */
    public function loadDefaults(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('letter-settings.update');
        $created = 0;

        foreach (config('letters.default_categories') as $index => $item) {
            $record = ReferenceItem::query()->firstOrCreate(
                ['type' => 'letter-categories', 'code' => $item['code']],
                ['name' => $item['name'], 'sort_order' => $index + 1, 'is_active' => true, 'attributes' => ['restricted' => ($item['restricted'] ?? false) ? 'yes' : 'no']],
            );
            $created += $record->wasRecentlyCreated ? 1 : 0;
        }

        $auditLogger->log('settings.letter_categories_loaded', metadata: ['created' => $created]);

        return back()->with('success', "{$created} jenis surat ditambahkan. Sesuaikan kode klasifikasinya di Master Data → Kategori Surat.");
    }
}
