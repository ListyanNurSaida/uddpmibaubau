<?php

namespace App\Http\Controllers\Logistics;

use App\Http\Controllers\Controller;
use App\Models\LogisticItem;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Models\ReferenceItem;
use App\Models\Warehouse;
use App\Services\Logistics\LogisticsOverview;
use App\Support\Format;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Saldo per barang/batch dan kartu stok dengan saldo berjalan.
 */
class StockController extends Controller
{
    public function __construct(protected LogisticsOverview $overview) {}

    public function index(Request $request): Response
    {
        Gate::authorize('logistic-stock.view');
        $view = $request->input('view') === 'lots' ? 'lots' : 'items';

        $records = $view === 'items'
            ? TableQuery::fromRequest($request, sortable: ['code', 'name', 'stock_quantity'], searchable: [], defaultSort: 'name', defaultDirection: 'asc')
                ->apply($this->itemQuery($request))->through(fn (LogisticItem $item) => $this->itemRow($item))
            : TableQuery::fromRequest($request, sortable: ['expiry_date', 'quantity'], searchable: [], defaultSort: 'expiry_date', defaultDirection: 'asc')
                ->apply($this->lotQuery($request))->through(fn (LogisticStockLot $lot) => $this->lotRow($lot));

        return Inertia::render('logistics/stock', [
            'records' => $records,
            'view' => $view,
            'query' => $request->only(['view', 'search', 'warehouse_id', 'category_id', 'status', 'expiry', 'sort', 'direction', 'per_page', 'page']),
            'options' => $this->options(),
            'expiryDays' => (int) config('udd.logistics.expiry_warning_days', 90),
            'can' => ['export' => $request->user()->can('logistic-stock.export')],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('logistic-stock.export');
        $lots = $request->input('view') === 'lots';

        return response()->streamDownload(function () use ($request, $lots): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            if ($lots) {
                fputcsv($out, ['Kode', 'Barang', 'Gudang', 'Batch', 'Kedaluwarsa', 'Nomor seri', 'Saldo', 'Satuan', 'Sisa hari']);
                $this->lotQuery($request)->orderBy('expiry_date')->chunk(500, function ($rows) use ($out): void {
                    foreach ($rows as $lot) {
                        $row = $this->lotRow($lot);
                        fputcsv($out, [$row['item_code'], $row['item_name'], $row['warehouse'], $row['batch_no'], $lot->expiry_date ? Format::date($lot->expiry_date) : '', $row['serial_no'], $row['quantity'], $row['unit'], $row['days_left']]);
                    }
                });
            } else {
                fputcsv($out, ['Kode', 'Barang', 'Kategori', 'Satuan', 'Saldo', 'Stok minimum', 'Stok maksimum', 'Status']);
                $this->itemQuery($request)->orderBy('name')->chunk(500, function ($rows) use ($out): void {
                    foreach ($rows as $item) {
                        $row = $this->itemRow($item);
                        fputcsv($out, [$row['code'], $row['name'], $row['category'], $row['unit'], $row['stock'], $row['min_stock'], $row['max_stock'], $row['status_label']]);
                    }
                });
            }

            fclose($out);
        }, ($lots ? 'saldo-batch-' : 'saldo-barang-').now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function card(Request $request): Response
    {
        Gate::authorize('logistic-stock.view');
        $data = $this->cardData($request);

        return Inertia::render('logistics/card', [
            ...$data,
            'items' => LogisticItem::query()->orderBy('name')->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'query' => $request->only(['item_id', 'warehouse_id', 'from', 'to', 'page', 'per_page']),
            'can' => ['export' => $request->user()->can('logistic-stock.export')],
        ]);
    }

    public function cardExport(Request $request): StreamedResponse
    {
        Gate::authorize('logistic-stock.export');
        $item = LogisticItem::query()->findOrFail($request->integer('item_id'));
        [$query, $opening] = $this->cardQuery($request, $item);

        return response()->streamDownload(function () use ($query, $opening, $item): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ["Kartu stok {$item->code} {$item->name}"]);
            fputcsv($out, ['Waktu', 'Dokumen', 'Jenis', 'Gudang', 'Batch/ED/SN', 'Masuk', 'Keluar', 'Saldo', 'Petugas', 'Keterangan']);
            fputcsv($out, ['', '', 'Saldo awal', '', '', '', '', $opening, '', '']);
            $balance = $opening;

            $query->with(['document:id,number', 'warehouse:id,name', 'lot', 'user:id,name'])->chunk(500, function ($movements) use ($out, &$balance): void {
                foreach ($movements as $movement) {
                    $quantity = (float) $movement->quantity;
                    $balance = round($balance + $quantity, 3);
                    fputcsv($out, [Format::dateTime($movement->occurred_at), $movement->document->number, config("logistics.movement_types.{$movement->type}"), $movement->warehouse->name,
                        $movement->lot->label(), $quantity > 0 ? $quantity : '', $quantity < 0 ? -$quantity : '', $balance, $movement->user?->name, $movement->note]);
                }
            });

            fclose($out);
        }, "kartu-stok-{$item->code}-".now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function cardData(Request $request): array
    {
        $item = $request->filled('item_id') ? LogisticItem::query()->with(['unit:id,name', 'category:id,name'])->find($request->integer('item_id')) : null;

        if (! $item) {
            return ['item' => null, 'movements' => null, 'opening' => 0, 'closing' => 0];
        }

        [$query, $opening] = $this->cardQuery($request, $item);
        $closing = round($opening + (float) (clone $query)->sum('quantity'), 3);
        $page = $query->with(['document:id,number,type', 'warehouse:id,name', 'lot', 'user:id,name'])
            ->paginate(TableQuery::resolvePerPage($request->input('per_page'), $request->user()))->withQueryString();

        $first = $page->getCollection()->first();
        $balance = $first ? round($opening + (float) (clone $query)->where('logistic_movements.id', '<', $first->id)->sum('quantity'), 3) : $opening;

        return [
            'item' => ['id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'unit' => $item->unit?->name, 'category' => $item->category?->name, 'min_stock' => (float) $item->min_stock],
            'movements' => $page->through(function (LogisticMovement $movement) use (&$balance): array {
                $quantity = (float) $movement->quantity;
                $balance = round($balance + $quantity, 3);

                return [
                    'id' => $movement->id, 'occurred_at' => $movement->occurred_at->toIso8601String(), 'document_id' => $movement->logistic_document_id,
                    'document_number' => $movement->document->number, 'type_label' => config("logistics.movement_types.{$movement->type}", $movement->type),
                    'warehouse' => $movement->warehouse->name, 'lot' => $movement->lot->label(), 'in' => $quantity > 0 ? $quantity : null, 'out' => $quantity < 0 ? -$quantity : null,
                    'balance' => $balance, 'user' => $movement->user?->name, 'note' => $movement->note, 'is_reversal' => $movement->reversal_of_id !== null,
                ];
            }),
            'opening' => $opening,
            'closing' => $closing,
        ];
    }

    /**
     * @return array{0: Builder<LogisticMovement>, 1: float}
     */
    protected function cardQuery(Request $request, LogisticItem $item): array
    {
        $base = fn () => LogisticMovement::query()->where('logistic_item_id', $item->id)
            ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where('warehouse_id', $request->integer('warehouse_id')));
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : null;
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : null;
        $opening = $from ? round((float) $base()->where('occurred_at', '<', $from)->sum('quantity'), 3) : 0.0;

        $query = $base()->when($from, fn (Builder $q) => $q->where('occurred_at', '>=', $from))->when($to, fn (Builder $q) => $q->where('occurred_at', '<=', $to))->orderBy('logistic_movements.id');

        return [$query, $opening];
    }

    /**
     * @return Builder<LogisticItem>
     */
    protected function itemQuery(Request $request): Builder
    {
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $query = $this->overview->balances($warehouseId)->with(['category:id,name', 'unit:id,name'])
            ->where('is_active', true)
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%';
                $q->where(fn (Builder $s) => $s->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('brand', 'like', $term));
            });

        if (in_array($request->input('status'), ['out', 'low', 'over'], true)) {
            $this->overview->whereStatus($query, (string) $request->input('status'), $warehouseId);
        }

        return $query;
    }

    /**
     * @return Builder<LogisticStockLot>
     */
    protected function lotQuery(Request $request): Builder
    {
        $query = match ($request->input('expiry')) {
            'expiring' => $this->overview->expiringLots(),
            'expired' => $this->overview->expiredLots(),
            default => LogisticStockLot::query()->where('quantity', '>', 0),
        };

        return $query->with(['item.unit:id,name', 'warehouse:id,name'])
            ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->whereHas('item', fn (Builder $i) => $i->where('category_id', $request->integer('category_id'))))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%';
                $q->where(fn (Builder $s) => $s->where('batch_no', 'like', $term)->orWhere('serial_no', 'like', $term)
                    ->orWhereHas('item', fn (Builder $i) => $i->where('name', 'like', $term)->orWhere('code', 'like', $term)));
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function itemRow(LogisticItem $item): array
    {
        $stock = round((float) $item->getAttribute('stock_quantity'), 3);
        $status = LogisticsOverview::status($item, $stock);

        return [
            'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'category' => $item->category?->name, 'unit' => $item->unit?->name,
            'stock' => $stock, 'min_stock' => (float) $item->min_stock, 'max_stock' => $item->max_stock === null ? null : (float) $item->max_stock,
            'status' => $status, 'status_label' => ['out' => 'Habis', 'low' => 'Di bawah minimum', 'over' => 'Melebihi maksimum', 'ok' => 'Aman'][$status],
            'tracked' => $item->track_batch || $item->track_expiry || $item->track_serial,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function lotRow(LogisticStockLot $lot): array
    {
        $days = $lot->expiry_date ? (int) today()->diffInDays($lot->expiry_date, false) : null;

        return [
            'id' => $lot->id, 'item_id' => $lot->logistic_item_id, 'item_code' => $lot->item->code, 'item_name' => $lot->item->name, 'unit' => $lot->item->unit?->name,
            'warehouse' => $lot->warehouse->name, 'batch_no' => $lot->batch_no, 'serial_no' => $lot->serial_no, 'expiry_date' => $lot->expiry_date?->toDateString(),
            'quantity' => (float) $lot->quantity, 'days_left' => $days,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function options(): array
    {
        return [
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'categories' => ReferenceItem::query()->ofType('logistic-categories')->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
