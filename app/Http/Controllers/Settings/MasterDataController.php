<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\MasterData\MasterDataCatalog;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Satu layar untuk seluruh master data berbasis tipe.
 */
class MasterDataController extends Controller
{
    public function __construct(
        protected MasterDataCatalog $catalog,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request, ?string $type = null): Response
    {
        Gate::authorize('master-data.view');

        $type ??= array_key_first($this->catalog->types());
        abort_unless($this->catalog->exists($type), 404);

        $records = TableQuery::fromRequest($request, sortable: ['code', 'name', 'sort_order'], searchable: ['code', 'name'], defaultSort: 'sort_order', defaultDirection: 'asc')
            ->apply(ReferenceItem::query()->ofType($type));

        return Inertia::render('settings-admin/master-data', [
            'type' => $type,
            'definition' => $this->catalog->type($type),
            'types' => collect($this->catalog->types())->map(fn (array $definition, string $key) => ['value' => $key, 'label' => $definition['label'], 'group' => $definition['group']])->values(),
            'records' => $records,
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page']),
            'can' => [
                'create' => $request->user()->can('master-data.create'),
                'update' => $request->user()->can('master-data.update'),
                'delete' => $request->user()->can('master-data.delete'),
            ],
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        Gate::authorize('master-data.create');
        abort_unless($this->catalog->exists($type), 404);

        $this->uppercaseCode($request);
        $validated = $request->validate($this->catalog->rules($type), attributes: $this->catalog->attributeNames($type));
        $item = ReferenceItem::query()->create([...$this->normalize($type, $validated), 'type' => $type]);

        $this->auditLogger->log('master_data.created', $item, newValues: $item->only(['type', 'code', 'name', 'attributes']));

        return back()->with('success', $this->catalog->type($type)['label'].' ditambahkan.');
    }

    public function update(Request $request, string $type, ReferenceItem $item): RedirectResponse
    {
        Gate::authorize('master-data.update');
        abort_unless($item->type === $type, 404);

        $this->uppercaseCode($request);
        $validated = $request->validate($this->catalog->rules($type, $item), attributes: $this->catalog->attributeNames($type));

        if ($item->is_system && $validated['code'] !== $item->code) {
            return back()->with('error', 'Kode data baku sistem tidak dapat diubah.');
        }

        $item->update($this->normalize($type, $validated));

        if ($item->wasChanged()) {
            $this->auditLogger->logModelChange('master_data.updated', $item);
        }

        return back()->with('success', $this->catalog->type($type)['label'].' diperbarui.');
    }

    public function destroy(string $type, ReferenceItem $item): RedirectResponse
    {
        Gate::authorize('master-data.delete');
        abort_unless($item->type === $type, 404);

        if ($item->is_system) {
            return back()->with('error', 'Data baku sistem tidak dapat dihapus. Nonaktifkan bila tidak digunakan.');
        }

        $item->delete();
        $this->auditLogger->log('master_data.deleted', $item, oldValues: $item->only(['type', 'code', 'name']));

        return back()->with('success', $this->catalog->type($type)['label'].' dihapus.');
    }

    public function storeOption(Request $request, string $type, string $field): RedirectResponse
    {
        Gate::authorize('master-data.create');
        abort_unless($this->catalog->isManageableSelect($type, $field), 404);

        $validated = $request->validate(
            ['label' => ['required', 'string', 'max:100']],
            attributes: ['label' => 'nama pilihan'],
        );

        $created = $this->catalog->addFieldOption($type, $field, $validated['label'], $request->user());
        $this->auditLogger->log('master_data.option_created', metadata: ['type' => $type, 'field' => $field, ...$created]);

        return back()->with('success', "Pilihan \"{$created['label']}\" ditambahkan.");
    }

    public function updateOption(Request $request, string $type, string $field, string $option): RedirectResponse
    {
        Gate::authorize('master-data.update');
        abort_unless($this->catalog->isManageableSelect($type, $field), 404);

        $validated = $request->validate(
            ['label' => ['required', 'string', 'max:100']],
            attributes: ['label' => 'nama pilihan'],
        );

        $label = $this->catalog->updateFieldOption($type, $field, $option, $validated['label'], $request->user());
        $this->auditLogger->log('master_data.option_updated', metadata: ['type' => $type, 'field' => $field, 'key' => $option, 'label' => $label]);

        return back()->with('success', "Pilihan \"{$label}\" diperbarui.");
    }

    public function destroyOption(Request $request, string $type, string $field, string $option): RedirectResponse
    {
        Gate::authorize('master-data.delete');
        abort_unless($this->catalog->isManageableSelect($type, $field), 404);

        $result = $this->catalog->deleteFieldOption($type, $field, $option, $request->user());
        $event = $result['deactivated'] ? 'master_data.option_deactivated' : 'master_data.option_deleted';
        $this->auditLogger->log($event, metadata: [
            'type' => $type,
            'field' => $field,
            'key' => $option,
            'label' => $result['label'],
            'deactivated' => $result['deactivated'],
        ]);

        $message = $result['deactivated']
            ? "Pilihan \"{$result['label']}\" dinonaktifkan karena sudah digunakan pada data lain."
            : "Pilihan \"{$result['label']}\" dihapus.";

        return back()->with('success', $message);
    }

    /**
     * Kode disimpan dalam huruf kapital; samakan sebelum cek keunikan.
     */
    protected function uppercaseCode(Request $request): void
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtoupper(trim($request->input('code')))]);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function normalize(string $type, array $validated): array
    {
        $fields = $this->catalog->type($type)['fields'];
        $attributes = collect($fields)->mapWithKeys(function (array $field, string $key) use ($validated) {
            $value = $validated['attributes'][$key] ?? null;

            return [$key => $value === null || $value === '' ? null : ($field['type'] === 'number' ? $value + 0 : $value)];
        })->filter(fn ($value) => $value !== null)->all();

        return [
            'code' => strtoupper($validated['code']),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'attributes' => $attributes === [] ? null : $attributes,
        ];
    }
}
