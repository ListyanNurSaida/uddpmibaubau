<?php

namespace App\Http\Controllers\Logistics;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WorkUnit;
use App\Support\TableQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan penerimaan, pengeluaran, vendor, dan stock opname.
 * Saldo dan batch tersedia di halaman Saldo Stok. Nilai rupiah berasal dari
 * harga dokumen (bukan penilaian persediaan — metode menunggu ketetapan keuangan).
 */
class LogisticReportController extends Controller
{
    public const TABS = [
        'receipts' => 'Penerimaan',
        'issues' => 'Pengeluaran',
        'vendors' => 'Vendor',
        'opname' => 'Stock opname',
    ];

    public function index(Request $request): Response
    {
        Gate::authorize('logistic-stock.view');
        $tab = $this->tab($request);
        [$from, $to] = $this->period($request);

        $records = (new TableQuery(sort: null, direction: 'asc', search: null, searchable: [], perPage: TableQuery::resolvePerPage($request->input('per_page'), $request->user())))
            ->apply($this->query($tab, $request, $from, $to));

        return Inertia::render('logistics/reports', [
            'tab' => $tab,
            'tabs' => collect(self::TABS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'columns' => $this->columns($tab),
            'records' => $records->through(fn (object $row) => $this->present($tab, $row)),
            'totals' => $this->totals($tab, $request, $from, $to),
            'query' => [...$request->only(['tab', 'warehouse_id', 'vendor_id', 'work_unit_id', 'search', 'per_page', 'page']), 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'options' => [
                'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
                'vendors' => Vendor::query()->orderBy('name')->get(['id', 'name']),
                'work_units' => WorkUnit::query()->orderBy('name')->get(['id', 'name']),
            ],
            'can' => ['export' => $request->user()->can('logistic-stock.export')],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('logistic-stock.export');
        $tab = $this->tab($request);
        [$from, $to] = $this->period($request);
        $query = $this->query($tab, $request, $from, $to);
        $columns = $this->columns($tab);

        return response()->streamDownload(function () use ($query, $columns, $tab): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($columns, 'label'));

            foreach ($query->cursor() as $row) {
                $values = $this->present($tab, $row);
                fputcsv($out, array_map(fn (array $column) => $values[$column['key']] ?? '', $columns));
            }

            fclose($out);
        }, "laporan-logistik-{$tab}-{$from->format('Ymd')}-{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function tab(Request $request): string
    {
        return array_key_exists((string) $request->input('tab'), self::TABS) ? (string) $request->input('tab') : 'receipts';
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function period(Request $request): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : today()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : today()->endOfDay();

        return [$from, $to->lt($from) ? $from->copy()->endOfDay() : $to];
    }

    protected function query(string $tab, Request $request, Carbon $from, Carbon $to): Builder
    {
        $search = $request->filled('search') ? '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%' : null;
        $itemSearch = fn (Builder $q) => $search ? $q->where(fn (Builder $s) => $s->where('i.name', 'like', $search)->orWhere('i.code', 'like', $search)->orWhere('d.number', 'like', $search)) : $q;

        return match ($tab) {
            'receipts' => DB::table('logistic_document_lines as l')
                ->join('logistic_documents as d', 'd.id', '=', 'l.logistic_document_id')
                ->join('logistic_items as i', 'i.id', '=', 'l.logistic_item_id')
                ->leftJoin('reference_items as u', 'u.id', '=', 'i.unit_id')
                ->leftJoin('vendors as v', 'v.id', '=', 'd.vendor_id')
                ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
                ->where('d.type', 'goods_receipt')->whereIn('d.status', ['posted', 'rejected'])
                ->whereDate('d.document_date', '>=', $from->toDateString())->whereDate('d.document_date', '<=', $to->toDateString())
                ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where('d.warehouse_id', $request->integer('warehouse_id')))
                ->when($request->filled('vendor_id'), fn (Builder $q) => $q->where('d.vendor_id', $request->integer('vendor_id')))
                ->tap($itemSearch)
                ->select(['d.id as document_id', 'd.document_date', 'd.number', 'd.reference_number', 'v.name as vendor', 'w.name as warehouse', 'i.code', 'i.name as item', 'u.name as unit',
                    'l.batch_no', 'l.expiry_date', 'l.quantity', 'l.accepted_quantity', 'l.rejected_quantity', 'l.reject_reason', 'l.unit_price'])
                ->orderBy('d.document_date')->orderBy('d.id')->orderBy('l.id'),
            'issues' => DB::table('logistic_movements as m')
                ->join('logistic_documents as d', 'd.id', '=', 'm.logistic_document_id')
                ->join('logistic_items as i', 'i.id', '=', 'm.logistic_item_id')
                ->join('logistic_stock_lots as s', 's.id', '=', 'm.logistic_stock_lot_id')
                ->leftJoin('reference_items as u', 'u.id', '=', 'i.unit_id')
                ->leftJoin('work_units as wu', 'wu.id', '=', 'd.work_unit_id')
                ->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')
                ->leftJoin('users as r', 'r.id', '=', 'd.requester_id')
                ->where('m.type', 'issue_request')->whereIn('d.status', ['issued', 'received'])
                ->whereBetween('m.occurred_at', [$from, $to])
                ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where('m.warehouse_id', $request->integer('warehouse_id')))
                ->when($request->filled('work_unit_id'), fn (Builder $q) => $q->where('d.work_unit_id', $request->integer('work_unit_id')))
                ->tap($itemSearch)
                ->select(['d.id as document_id', 'm.occurred_at', 'd.number', 'd.emergency', 'd.purpose', 'wu.name as work_unit', 'r.name as requester', 'd.recipient_name', 'w.name as warehouse',
                    'i.code', 'i.name as item', 'u.name as unit', 's.batch_no', 's.expiry_date', 'm.quantity'])
                ->orderBy('m.occurred_at')->orderBy('m.id'),
            'vendors' => DB::table('vendors as v')
                ->leftJoin('logistic_documents as d', fn ($join) => $join->on('d.vendor_id', '=', 'v.id')->whereDate('d.document_date', '>=', $from->toDateString())->whereDate('d.document_date', '<=', $to->toDateString()))
                ->leftJoin('logistic_document_lines as l', fn ($join) => $join->on('l.logistic_document_id', '=', 'd.id')->where('d.type', 'goods_receipt')->whereIn('d.status', ['posted', 'rejected']))
                ->when($request->filled('vendor_id'), fn (Builder $q) => $q->where('v.id', $request->integer('vendor_id')))
                ->when($search, fn (Builder $q) => $q->where(fn (Builder $s) => $s->where('v.name', 'like', $search)->orWhere('v.code', 'like', $search)))
                ->groupBy('v.id', 'v.code', 'v.name')
                ->select(['v.id', 'v.code', 'v.name'])
                ->selectRaw("COUNT(DISTINCT CASE WHEN d.type = 'purchase_order' AND d.status NOT IN ('draft', 'cancelled') THEN d.id END) AS orders")
                ->selectRaw("COUNT(DISTINCT CASE WHEN d.type = 'goods_receipt' AND d.status IN ('posted', 'rejected') THEN d.id END) AS receipts")
                ->selectRaw('COALESCE(SUM(l.accepted_quantity * COALESCE(l.unit_price, 0) * (1 + COALESCE(l.tax_percent, 0) / 100)), 0) AS accepted_value')
                ->selectRaw('COALESCE(SUM(l.accepted_quantity), 0) AS accepted_qty')
                ->selectRaw('COALESCE(SUM(l.rejected_quantity), 0) AS rejected_qty')
                ->selectRaw("COUNT(DISTINCT CASE WHEN d.type = 'vendor_return' AND d.status = 'posted' THEN d.id END) AS returns")
                ->orderBy('v.name'),
            'opname' => DB::table('logistic_document_lines as l')
                ->join('logistic_documents as d', 'd.id', '=', 'l.logistic_document_id')
                ->join('logistic_items as i', 'i.id', '=', 'l.logistic_item_id')
                ->leftJoin('reference_items as u', 'u.id', '=', 'i.unit_id')
                ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
                ->where('d.type', 'opname')->whereIn('d.status', ['posted', 'reversed'])
                ->whereDate('d.document_date', '>=', $from->toDateString())->whereDate('d.document_date', '<=', $to->toDateString())
                ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where('d.warehouse_id', $request->integer('warehouse_id')))
                ->tap($itemSearch)
                ->select(['d.id as document_id', 'd.document_date', 'd.number', 'd.status', 'w.name as warehouse', 'i.code', 'i.name as item', 'u.name as unit', 'l.batch_no', 'l.expiry_date',
                    'l.system_quantity', 'l.accepted_quantity', 'l.note'])
                ->orderBy('d.document_date')->orderBy('d.id')->orderBy('l.id'),
        };
    }

    /**
     * @return array<string, float|int>
     */
    protected function totals(string $tab, Request $request, Carbon $from, Carbon $to): array
    {
        $rows = $this->query($tab, $request, $from, $to)->get();

        return match ($tab) {
            'receipts' => [
                'Baris' => $rows->count(),
                'Diterima (qty)' => round($rows->sum(fn ($row) => (float) $row->accepted_quantity), 3),
                'Ditolak (qty)' => round($rows->sum(fn ($row) => (float) $row->rejected_quantity), 3),
                'Nilai diterima (Rp)' => round($rows->sum(fn ($row) => (float) $row->accepted_quantity * (float) $row->unit_price), 2),
            ],
            'issues' => ['Baris' => $rows->count(), 'Dokumen' => $rows->pluck('number')->unique()->count(), 'Jumlah keluar' => round($rows->sum(fn ($row) => -(float) $row->quantity), 3)],
            'vendors' => ['Vendor' => $rows->count(), 'PO' => (int) $rows->sum('orders'), 'Penerimaan' => (int) $rows->sum('receipts'), 'Nilai diterima (Rp)' => round((float) $rows->sum('accepted_value'), 2)],
            'opname' => [
                'Baris' => $rows->count(),
                'Baris selisih' => $rows->filter(fn ($row) => abs((float) $row->accepted_quantity - (float) $row->system_quantity) > 0.0005)->count(),
                'Selisih lebih' => round($rows->sum(fn ($row) => max(0, (float) $row->accepted_quantity - (float) $row->system_quantity)), 3),
                'Selisih kurang' => round($rows->sum(fn ($row) => max(0, (float) $row->system_quantity - (float) $row->accepted_quantity)), 3),
            ],
        };
    }

    /**
     * @return list<array{key: string, label: string, align?: string}>
     */
    protected function columns(string $tab): array
    {
        return match ($tab) {
            'receipts' => [
                ['key' => 'date', 'label' => 'Tanggal'], ['key' => 'number', 'label' => 'Nomor'], ['key' => 'reference', 'label' => 'Surat jalan'], ['key' => 'vendor', 'label' => 'Vendor'],
                ['key' => 'warehouse', 'label' => 'Gudang'], ['key' => 'item', 'label' => 'Barang'], ['key' => 'batch', 'label' => 'Batch'], ['key' => 'expiry', 'label' => 'Kedaluwarsa'],
                ['key' => 'quantity', 'label' => 'Datang', 'align' => 'right'], ['key' => 'accepted', 'label' => 'Diterima', 'align' => 'right'], ['key' => 'rejected', 'label' => 'Ditolak', 'align' => 'right'],
                ['key' => 'reason', 'label' => 'Alasan tolak'], ['key' => 'price', 'label' => 'Harga satuan', 'align' => 'right'], ['key' => 'value', 'label' => 'Nilai diterima', 'align' => 'right'],
            ],
            'issues' => [
                ['key' => 'date', 'label' => 'Waktu keluar'], ['key' => 'number', 'label' => 'Nomor'], ['key' => 'work_unit', 'label' => 'Unit'], ['key' => 'requester', 'label' => 'Pemohon/penerima'],
                ['key' => 'warehouse', 'label' => 'Gudang'], ['key' => 'item', 'label' => 'Barang'], ['key' => 'batch', 'label' => 'Batch'], ['key' => 'expiry', 'label' => 'Kedaluwarsa'],
                ['key' => 'quantity', 'label' => 'Jumlah', 'align' => 'right'], ['key' => 'purpose', 'label' => 'Keperluan'], ['key' => 'emergency', 'label' => 'Darurat'],
            ],
            'vendors' => [
                ['key' => 'code', 'label' => 'Kode'], ['key' => 'name', 'label' => 'Vendor'], ['key' => 'orders', 'label' => 'PO', 'align' => 'right'], ['key' => 'receipts', 'label' => 'Penerimaan', 'align' => 'right'],
                ['key' => 'accepted_qty', 'label' => 'Qty diterima', 'align' => 'right'], ['key' => 'rejected_qty', 'label' => 'Qty ditolak', 'align' => 'right'], ['key' => 'reject_rate', 'label' => '% ditolak', 'align' => 'right'],
                ['key' => 'returns', 'label' => 'Retur', 'align' => 'right'], ['key' => 'accepted_value', 'label' => 'Nilai diterima (Rp)', 'align' => 'right'],
            ],
            'opname' => [
                ['key' => 'date', 'label' => 'Tanggal'], ['key' => 'number', 'label' => 'Nomor'], ['key' => 'warehouse', 'label' => 'Gudang'], ['key' => 'item', 'label' => 'Barang'], ['key' => 'batch', 'label' => 'Batch'],
                ['key' => 'expiry', 'label' => 'Kedaluwarsa'], ['key' => 'system', 'label' => 'Sistem', 'align' => 'right'], ['key' => 'counted', 'label' => 'Fisik', 'align' => 'right'],
                ['key' => 'difference', 'label' => 'Selisih', 'align' => 'right'], ['key' => 'note', 'label' => 'Keterangan'], ['key' => 'status', 'label' => 'Status'],
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(string $tab, object $row): array
    {
        $date = fn (?string $value) => $value ? Carbon::parse($value)->format('d/m/Y') : '';
        $qty = fn ($value) => $value === null ? '' : round((float) $value, 3);

        return match ($tab) {
            'receipts' => [
                'document_id' => $row->document_id, 'date' => $date($row->document_date), 'number' => $row->number, 'reference' => $row->reference_number, 'vendor' => $row->vendor,
                'warehouse' => $row->warehouse, 'item' => "{$row->code} — {$row->item}", 'batch' => $row->batch_no, 'expiry' => $date($row->expiry_date),
                'quantity' => $qty($row->quantity), 'accepted' => $qty($row->accepted_quantity), 'rejected' => $qty($row->rejected_quantity), 'reason' => $row->reject_reason,
                'price' => $row->unit_price === null ? '' : (float) $row->unit_price, 'value' => round((float) $row->accepted_quantity * (float) $row->unit_price, 2),
            ],
            'issues' => [
                'document_id' => $row->document_id, 'date' => Carbon::parse($row->occurred_at)->format('d/m/Y H:i'), 'number' => $row->number, 'work_unit' => $row->work_unit,
                'requester' => $row->requester ?? $row->recipient_name, 'warehouse' => $row->warehouse, 'item' => "{$row->code} — {$row->item}", 'batch' => $row->batch_no,
                'expiry' => $date($row->expiry_date), 'quantity' => $qty(-(float) $row->quantity), 'purpose' => $row->purpose, 'emergency' => $row->emergency ? 'Ya' : '',
            ],
            'vendors' => [
                'code' => $row->code, 'name' => $row->name, 'orders' => (int) $row->orders, 'receipts' => (int) $row->receipts, 'accepted_qty' => $qty($row->accepted_qty),
                'rejected_qty' => $qty($row->rejected_qty), 'returns' => (int) $row->returns, 'accepted_value' => round((float) $row->accepted_value, 2),
                'reject_rate' => ((float) $row->accepted_qty + (float) $row->rejected_qty) > 0 ? round((float) $row->rejected_qty / ((float) $row->accepted_qty + (float) $row->rejected_qty) * 100, 1) : '',
            ],
            'opname' => [
                'document_id' => $row->document_id, 'date' => $date($row->document_date), 'number' => $row->number, 'warehouse' => $row->warehouse, 'item' => "{$row->code} — {$row->item}",
                'batch' => $row->batch_no, 'expiry' => $date($row->expiry_date), 'system' => $qty($row->system_quantity), 'counted' => $qty($row->accepted_quantity),
                'difference' => round((float) $row->accepted_quantity - (float) $row->system_quantity, 3), 'note' => $row->note,
                'status' => config("logistics.statuses.{$row->status}"),
            ],
        };
    }
}
