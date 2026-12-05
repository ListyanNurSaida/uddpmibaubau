<?php

namespace App\Http\Controllers\Logistics;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\LogisticDocument;
use App\Models\LogisticDocumentLine;
use App\Models\LogisticItem;
use App\Models\LogisticStockLot;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master barang, vendor, dan gudang. Data yang sudah dipakai transaksi
 * tidak dapat dihapus — nonaktifkan saja agar riwayat tetap utuh.
 */
class LogisticMasterController extends Controller
{
    public const MASTERS = [
        'items' => ['label' => 'Barang', 'model' => LogisticItem::class],
        'vendors' => ['label' => 'Vendor', 'model' => Vendor::class],
        'warehouses' => ['label' => 'Gudang', 'model' => Warehouse::class],
    ];

    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request, string $master): Response
    {
        Gate::authorize('logistic-masters.view');
        $this->definition($master);
        $model = self::MASTERS[$master]['model'];

        $query = $model::query()
            ->when($master === 'items', fn (Builder $q) => $q->with(['category:id,name', 'unit:id,name', 'defaultWarehouse:id,name']))
            ->when($master === 'warehouses', fn (Builder $q) => $q->with('responsible:id,name'))
            ->when($request->filled('active'), fn (Builder $q) => $q->where('is_active', $request->input('active') === '1'))
            ->when($master === 'items' && $request->filled('category_id'), fn (Builder $q) => $q->where('category_id', $request->integer('category_id')));

        $records = TableQuery::fromRequest($request, sortable: ['code', 'name'], searchable: ['code', 'name'], defaultSort: 'name', defaultDirection: 'asc')->apply($query);

        return Inertia::render('logistics/masters', [
            'master' => $master,
            'masters' => collect(self::MASTERS)->map(fn (array $item, string $key) => ['key' => $key, 'label' => $item['label']])->values(),
            'records' => $records->through(fn (Model $record) => $this->row($master, $record)),
            'fields' => $this->fields($master),
            'query' => $request->only(['search', 'active', 'category_id', 'sort', 'direction', 'per_page', 'page']),
            'categories' => $master === 'items' ? ReferenceItem::query()->ofType('logistic-categories')->orderBy('sort_order')->orderBy('name')->get(['id', 'name']) : [],
            'can' => [
                'create' => $request->user()->can('logistic-masters.create'),
                'update' => $request->user()->can('logistic-masters.update'),
                'delete' => $request->user()->can('logistic-masters.delete'),
                'manageReference' => $request->user()->can('master-data.view'),
            ],
        ]);
    }

    public function store(Request $request, string $master): RedirectResponse
    {
        Gate::authorize('logistic-masters.create');
        $this->definition($master);
        $record = self::MASTERS[$master]['model']::query()->create($this->validated($request, $master));
        $this->audit->log("logistics.{$master}_created", $record, newValues: $record->only(['code', 'name']));

        return back()->with('success', self::MASTERS[$master]['label'].' ditambahkan.');
    }

    public function update(Request $request, string $master, int $id): RedirectResponse
    {
        Gate::authorize('logistic-masters.update');
        $this->definition($master);
        $record = self::MASTERS[$master]['model']::query()->findOrFail($id);
        $data = $this->validated($request, $master, $record);

        if ($master === 'items' && $this->itemUsed($record)) {
            // Aturan pelacakan tidak boleh diubah setelah ada stok/transaksi agar batch konsisten.
            foreach (['track_batch', 'track_expiry', 'track_serial'] as $flag) {
                if ((bool) $data[$flag] !== (bool) $record->{$flag}) {
                    throw ValidationException::withMessages([$flag => 'Pengaturan batch/kedaluwarsa/serial tidak dapat diubah setelah barang dipakai transaksi.']);
                }
            }
        }

        $record->fill($data)->save();
        $this->audit->logModelChange("logistics.{$master}_updated", $record);

        return back()->with('success', 'Perubahan disimpan.');
    }

    public function destroy(Request $request, string $master, int $id): RedirectResponse
    {
        Gate::authorize('logistic-masters.delete');
        $this->definition($master);
        $record = self::MASTERS[$master]['model']::query()->findOrFail($id);

        $used = match ($master) {
            'items' => $this->itemUsed($record) || Asset::query()->where('logistic_item_id', $record->id)->exists(),
            'vendors' => LogisticDocument::query()->where('vendor_id', $record->id)->exists(),
            'warehouses' => LogisticStockLot::query()->where('warehouse_id', $record->id)->exists() || LogisticDocument::query()->where('warehouse_id', $record->id)->orWhere('target_warehouse_id', $record->id)->exists(),
        };

        if ($used) {
            throw ValidationException::withMessages(['delete' => 'Data sudah dipakai transaksi sehingga tidak dapat dihapus. Nonaktifkan saja.']);
        }

        $this->audit->log("logistics.{$master}_deleted", $record, oldValues: $record->only(['code', 'name']));
        $record->delete();

        return back()->with('success', self::MASTERS[$master]['label'].' dihapus.');
    }

    protected function definition(string $master): void
    {
        abort_unless(array_key_exists($master, self::MASTERS), 404);
    }

    protected function itemUsed(Model $item): bool
    {
        return LogisticDocumentLine::query()->where('logistic_item_id', $item->getKey())->exists()
            || LogisticStockLot::query()->where('logistic_item_id', $item->getKey())->exists();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, string $master, ?Model $record = null): array
    {
        $table = (new (self::MASTERS[$master]['model']))->getTable();
        $common = [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique($table, 'code')->ignore($record?->getKey())],
            'name' => ['required', 'string', 'max:200'],
            'is_active' => ['boolean'],
        ];

        $rules = $common + match ($master) {
            'items' => [
                'category_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'logistic-categories')],
                'unit_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'logistic-units')],
                'brand' => ['nullable', 'string', 'max:120'],
                'specification' => ['nullable', 'string', 'max:2000'],
                'min_stock' => ['required', 'numeric', 'min:0', 'max:9999999'],
                'max_stock' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'gte:min_stock'],
                'track_batch' => ['boolean'],
                'track_expiry' => ['boolean'],
                'track_serial' => ['boolean'],
                'is_asset' => ['boolean'],
                'default_warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')],
                'storage_note' => ['nullable', 'string', 'max:255'],
            ],
            'vendors' => [
                'contact_name' => ['nullable', 'string', 'max:150'],
                'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
                'email' => ['nullable', 'email', 'max:150'],
                'address' => ['nullable', 'string', 'max:500'],
                'tax_number' => ['nullable', 'string', 'max:40'],
                'notes' => ['nullable', 'string', 'max:500'],
            ],
            'warehouses' => [
                'location' => ['nullable', 'string', 'max:255'],
                'responsible_user_id' => ['nullable', Rule::exists('users', 'id')->whereNull('hospital_id')],
                'notes' => ['nullable', 'string', 'max:500'],
            ],
        };

        $data = $request->validate($rules, attributes: collect($this->fields($master))->mapWithKeys(fn (array $field) => [$field['name'] => strtolower($field['label'])])->all());
        $data['code'] = strtoupper($data['code']);

        foreach (['is_active', 'track_batch', 'track_expiry', 'track_serial', 'is_asset'] as $flag) {
            if (array_key_exists($flag, $rules)) {
                $data[$flag] = $request->boolean($flag);
            }
        }

        return $data;
    }

    /**
     * Definisi kolom formulir (dipakai halaman React generik).
     *
     * @return list<array<string, mixed>>
     */
    protected function fields(string $master): array
    {
        $options = fn ($query) => $query->get(['id', 'name'])->map(fn ($item) => ['value' => (string) $item->id, 'label' => $item->name])->values()->all();
        $common = [
            ['name' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Nama', 'type' => 'text', 'required' => true],
        ];

        return [...$common, ...match ($master) {
            'items' => [
                ['name' => 'category_id', 'label' => 'Kategori', 'type' => 'select', 'options' => $options(ReferenceItem::query()->ofType('logistic-categories')->active()->orderBy('sort_order')->orderBy('name'))],
                ['name' => 'unit_id', 'label' => 'Satuan', 'type' => 'select', 'required' => true, 'options' => $options(ReferenceItem::query()->ofType('logistic-units')->active()->orderBy('sort_order')->orderBy('name'))],
                ['name' => 'brand', 'label' => 'Merek', 'type' => 'text'],
                ['name' => 'min_stock', 'label' => 'Stok minimum', 'type' => 'number', 'required' => true],
                ['name' => 'max_stock', 'label' => 'Stok maksimum', 'type' => 'number'],
                ['name' => 'default_warehouse_id', 'label' => 'Gudang utama', 'type' => 'select', 'options' => $options(Warehouse::query()->active()->orderBy('name'))],
                ['name' => 'storage_note', 'label' => 'Lokasi/rak penyimpanan', 'type' => 'text'],
                ['name' => 'specification', 'label' => 'Spesifikasi', 'type' => 'textarea', 'wide' => true],
                ['name' => 'track_batch', 'label' => 'Lacak batch/lot', 'type' => 'checkbox'],
                ['name' => 'track_expiry', 'label' => 'Lacak tanggal kedaluwarsa', 'type' => 'checkbox'],
                ['name' => 'track_serial', 'label' => 'Lacak nomor seri (per unit)', 'type' => 'checkbox'],
                ['name' => 'is_asset', 'label' => 'Termasuk aset/inventaris tetap', 'type' => 'checkbox'],
            ],
            'vendors' => [
                ['name' => 'contact_name', 'label' => 'Kontak', 'type' => 'text'],
                ['name' => 'phone', 'label' => 'Telepon', 'type' => 'text'],
                ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                ['name' => 'tax_number', 'label' => 'NPWP', 'type' => 'text'],
                ['name' => 'address', 'label' => 'Alamat', 'type' => 'textarea', 'wide' => true],
                ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'wide' => true],
            ],
            'warehouses' => [
                ['name' => 'location', 'label' => 'Lokasi', 'type' => 'text'],
                ['name' => 'responsible_user_id', 'label' => 'Penanggung jawab', 'type' => 'select', 'options' => $options(User::query()->whereNull('hospital_id')->where('is_active', true)->orderBy('name'))],
                ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'wide' => true],
            ],
        }, ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox']];
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(string $master, Model $record): array
    {
        $values = collect($this->fields($master))->mapWithKeys(function (array $field) use ($record) {
            $value = $record->getAttribute($field['name']);

            return [$field['name'] => match ($field['type']) {
                'checkbox' => (bool) $value,
                'number' => $value === null ? '' : (string) (float) $value,
                default => $value === null ? '' : (string) $value,
            }];
        })->all();

        return [
            'id' => $record->getKey(),
            'values' => $values,
            'summary' => match ($master) {
                'items' => array_filter([$record->category?->name, $record->unit?->name, $record->brand, $record->track_expiry ? 'ED' : null, $record->track_batch ? 'Batch' : null, $record->track_serial ? 'Serial' : null, $record->is_asset ? 'Aset' : null]),
                'vendors' => array_filter([$record->contact_name, $record->phone, $record->email]),
                'warehouses' => array_filter([$record->location, $record->responsible?->name]),
            },
            'is_active' => (bool) $record->getAttribute('is_active'),
        ];
    }
}
