<?php

use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\LogisticStockLot;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;

/**
 * Data dasar logistik untuk tes: dua gudang, satu vendor, barang biasa & ber-batch.
 */
function logisticsSetup(): void
{
    $test = test();
    $unit = ReferenceItem::query()->create(['type' => 'logistic-units', 'code' => 'PCS', 'name' => 'Pcs']);
    $test->warehouse = Warehouse::factory()->create(['name' => 'Gudang Utama']);
    $test->warehouse2 = Warehouse::factory()->create(['name' => 'Gudang Lab']);
    $test->vendor = Vendor::factory()->create();
    $test->item = LogisticItem::factory()->create(['name' => 'Kertas HVS', 'unit_id' => $unit->id, 'min_stock' => 10]);
    $test->reagent = LogisticItem::factory()->batched()->create(['name' => 'Reagen Anti-A', 'unit_id' => $unit->id]);
    $test->clerk = User::factory()->withPermissions(
        'logistic-masters.view', 'logistic-stock.view', 'logistic-stock.export', 'purchase-requests.view', 'purchase-requests.create', 'purchase-orders.view',
        'purchase-orders.create', 'purchase-orders.void', 'goods-receipts.view', 'goods-receipts.create', 'issue-requests.view', 'logistic-transactions.view',
        'logistic-transactions.create', 'stock-writeoffs.view', 'stock-writeoffs.create', 'stock-opnames.view', 'stock-opnames.create',
    )->create(['name' => 'Petugas Gudang']);
    $test->head = User::factory()->withPermissions(
        'logistic-stock.view', 'purchase-requests.view', 'purchase-requests.approve', 'purchase-requests.reject', 'purchase-orders.view', 'goods-receipts.view',
        'goods-receipts.approve', 'issue-requests.view', 'issue-requests.approve', 'issue-requests.reject', 'logistic-transactions.view', 'logistic-transactions.void',
        'stock-writeoffs.view', 'stock-writeoffs.approve', 'stock-writeoffs.reject', 'stock-opnames.view', 'stock-opnames.approve', 'stock-opnames.reject',
    )->create(['name' => 'Kepala UDD']);
}

/**
 * Terima barang dan langsung periksa (diterima seluruhnya).
 *
 * @param  list<array<string, mixed>>  $lines
 */
function receiveStock(array $lines, ?Warehouse $warehouse = null): LogisticDocument
{
    $test = test();
    $test->actingAs($test->clerk)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $test->vendor->id, 'warehouse_id' => ($warehouse ?? $test->warehouse)->id, 'reference_number' => 'SJ-1', 'lines' => $lines,
    ])->assertSessionHasNoErrors();
    $receipt = LogisticDocument::query()->where('type', 'goods_receipt')->latest('id')->firstOrFail();

    $test->actingAs($test->head)->post(route('logistics.documents.inspect', $receipt), [
        'results' => $receipt->lines->mapWithKeys(fn ($line) => [$line->id => ['accepted' => (float) $line->quantity, 'rejected' => 0]])->all(),
    ])->assertSessionHasNoErrors();

    return $receipt->fresh();
}

function stockOf(LogisticItem $item, ?Warehouse $warehouse = null): float
{
    return round((float) LogisticStockLot::query()->where('logistic_item_id', $item->id)
        ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))->sum('quantity'), 3);
}
