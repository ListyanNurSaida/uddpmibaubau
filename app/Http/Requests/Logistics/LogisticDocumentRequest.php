<?php

namespace App\Http\Requests\Logistics;

use App\Models\LogisticItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi dokumen logistik per tipe. Hak akses diperiksa di controller.
 */
class LogisticDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function type(): string
    {
        return (string) $this->route('document')?->type ?: (string) $this->input('type');
    }

    public function isEmergency(): bool
    {
        return $this->type() === 'issue_request' && $this->boolean('emergency');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->type();
        $activeWarehouse = Rule::exists('warehouses', 'id')->where('is_active', true);
        $activeVendor = Rule::exists('vendors', 'id')->where('is_active', true);
        $workUnit = Rule::exists('work_units', 'id');

        $rules = [
            'type' => [$this->route('document') ? 'nullable' : 'required', Rule::in(array_keys(config('logistics.types')))],
            'document_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item_id' => ['required', 'integer', Rule::exists('logistic_items', 'id')->where('is_active', true)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
        ];

        $lot = ['lines.*.lot_id' => ['nullable', 'integer', 'exists:logistic_stock_lots,id']];
        $batch = [
            'lines.*.batch_no' => ['nullable', 'string', 'max:60'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.serial_no' => ['nullable', 'string', 'max:80'],
        ];

        $specific = match ($type) {
            'purchase_request' => [
                'work_unit_id' => ['nullable', $workUnit],
                'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
                'purpose' => ['required', 'string', 'max:500'],
                'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            ],
            'purchase_order' => [
                'parent_id' => ['nullable', 'integer', Rule::exists('logistic_documents', 'id')->where('type', 'purchase_request')],
                'vendor_id' => ['required', $activeVendor],
                'expected_at' => ['nullable', 'date'],
                'purpose' => ['nullable', 'string', 'max:500'],
                'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999999'],
                'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ],
            'goods_receipt' => [
                'parent_id' => ['nullable', 'integer', Rule::exists('logistic_documents', 'id')->where('type', 'purchase_order')],
                'vendor_id' => ['required_without:parent_id', 'nullable', $activeVendor],
                'warehouse_id' => ['required', $activeWarehouse],
                'reference_number' => ['nullable', 'string', 'max:100'],
                'invoice_number' => ['nullable', 'string', 'max:100'],
                'lines.*.source_line_id' => ['nullable', 'integer'],
                'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
                'lines.*.condition' => ['nullable', Rule::in(array_keys(config('logistics.conditions')))],
                'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            ] + $batch,
            'issue_request' => $this->isEmergency() ? [
                'warehouse_id' => ['required', $activeWarehouse],
                'work_unit_id' => ['nullable', $workUnit],
                'recipient_name' => ['required', 'string', 'max:150'],
                'purpose' => ['required', 'string', 'max:500'],
            ] + $lot : [
                'work_unit_id' => ['nullable', $workUnit],
                'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
                'purpose' => ['required', 'string', 'max:500'],
            ],
            'transfer' => [
                'warehouse_id' => ['required', $activeWarehouse],
                'target_warehouse_id' => ['required', 'different:warehouse_id', $activeWarehouse],
                'purpose' => ['nullable', 'string', 'max:500'],
            ] + $lot,
            'vendor_return' => [
                'warehouse_id' => ['required', $activeWarehouse],
                'vendor_id' => ['required', Rule::exists('vendors', 'id')],
                'reference_number' => ['nullable', 'string', 'max:100'],
                'purpose' => ['required', 'string', 'max:500'],
            ] + $lot,
            'unit_return' => [
                'warehouse_id' => ['required', $activeWarehouse],
                'work_unit_id' => ['nullable', $workUnit],
                'purpose' => ['required', 'string', 'max:500'],
                'lines.*.condition' => ['required', Rule::in(array_keys(config('logistics.conditions')))],
            ] + $batch,
            'writeoff' => [
                'warehouse_id' => ['required', $activeWarehouse],
                'reason_type' => ['required', Rule::in(array_keys(config('logistics.writeoff_reasons')))],
                'purpose' => ['required', 'string', 'max:1000'],
                'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            ] + $lot,
            'opname' => [
                'warehouse_id' => ['required', $activeWarehouse],
                'category_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'logistic-categories')],
            ],
            default => [],
        };

        if ($type === 'opname') {
            // Daftar hitung diambil dari saldo sistem saat opname dimulai.
            unset($rules['lines'], $rules['lines.*.item_id'], $rules['lines.*.quantity'], $rules['lines.*.note']);
        }

        return array_merge($rules, $specific);
    }

    /**
     * Barang bernomor seri: satu baris = satu unit. Barang ber-batch/kedaluwarsa
     * wajib mencatat batch dan tanggal kedaluwarsanya saat masuk.
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = LogisticItem::query()->whereIn('id', collect($this->input('lines', []))->pluck('item_id'))->get()->keyBy('id');
            $inbound = in_array($this->type(), ['goods_receipt', 'unit_return'], true);

            foreach ($this->input('lines', []) as $index => $line) {
                $item = $items[$line['item_id']] ?? null;

                if (! $item) {
                    continue;
                }

                if ($item->track_serial && (float) $line['quantity'] !== 1.0 && in_array($this->type(), ['goods_receipt', 'unit_return'], true)) {
                    $validator->errors()->add("lines.{$index}.quantity", "{$item->name} bernomor seri: isi satu baris per unit (jumlah 1).");
                }

                if ($inbound && $item->track_batch && blank($line['batch_no'] ?? null)) {
                    $validator->errors()->add("lines.{$index}.batch_no", "Nomor batch/lot {$item->name} wajib diisi.");
                }

                if ($inbound && $item->track_expiry && blank($line['expiry_date'] ?? null)) {
                    $validator->errors()->add("lines.{$index}.expiry_date", "Tanggal kedaluwarsa {$item->name} wajib diisi.");
                }

                if ($inbound && $item->track_serial && blank($line['serial_no'] ?? null)) {
                    $validator->errors()->add("lines.{$index}.serial_no", "Nomor seri {$item->name} wajib diisi.");
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang', 'target_warehouse_id' => 'gudang tujuan', 'vendor_id' => 'vendor', 'work_unit_id' => 'unit',
            'purpose' => 'keperluan/keterangan', 'needed_by' => 'tanggal dibutuhkan', 'reason_type' => 'jenis kejadian', 'recipient_name' => 'nama penerima',
            'lines' => 'daftar barang', 'lines.*.item_id' => 'barang', 'lines.*.quantity' => 'jumlah', 'lines.*.unit_price' => 'harga satuan',
            'lines.*.tax_percent' => 'pajak (%)', 'lines.*.batch_no' => 'batch', 'lines.*.expiry_date' => 'kedaluwarsa', 'lines.*.condition' => 'kondisi',
            'reference_number' => 'nomor surat jalan', 'invoice_number' => 'nomor faktur', 'file' => 'bukti',
        ];
    }

    /**
     * Data header dokumen (tanpa baris).
     *
     * @return array<string, mixed>
     */
    public function documentData(): array
    {
        $keys = ['document_date', 'notes', 'work_unit_id', 'needed_by', 'purpose', 'parent_id', 'vendor_id', 'expected_at', 'warehouse_id',
            'target_warehouse_id', 'reference_number', 'invoice_number', 'reason_type', 'recipient_name'];

        return collect($this->validated())->only($keys)->filter(fn ($value) => $value !== null && $value !== '')->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function documentLines(): array
    {
        return array_values(array_map(fn (array $line) => collect($line)->filter(fn ($value) => $value !== null && $value !== '')->all(), (array) ($this->validated()['lines'] ?? [])));
    }
}
