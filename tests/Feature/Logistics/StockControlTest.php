<?php

use App\Models\LogisticDocument;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Models\User;

require_once __DIR__.'/helpers.php';

beforeEach(fn () => logisticsSetup());

test('transfers move the same batch between warehouses', function () {
    receiveStock([['item_id' => $this->reagent->id, 'quantity' => 6, 'batch_no' => 'B7', 'expiry_date' => now()->addYear()->toDateString()]]);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'target_warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 2]],
    ])->assertSessionHasErrors('target_warehouse_id');

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'target_warehouse_id' => $this->warehouse2->id, 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 2]],
    ])->assertSessionHasNoErrors();

    $target = LogisticStockLot::query()->where('warehouse_id', $this->warehouse2->id)->firstOrFail();
    expect(stockOf($this->reagent, $this->warehouse))->toBe(4.0)
        ->and(stockOf($this->reagent, $this->warehouse2))->toBe(2.0)
        ->and($target->batch_no)->toBe('B7')
        ->and(stockOf($this->reagent))->toBe(6.0);
});

test('vendor and unit returns adjust stock; write-offs need approval by another officer', function () {
    receiveStock([['item_id' => $this->item->id, 'quantity' => 20]]);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'vendor_return', 'warehouse_id' => $this->warehouse->id, 'vendor_id' => $this->vendor->id, 'purpose' => 'Cacat produksi', 'lines' => [['item_id' => $this->item->id, 'quantity' => 3]],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'unit_return', 'warehouse_id' => $this->warehouse->id, 'purpose' => 'Sisa kegiatan', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1, 'condition' => 'good']],
    ])->assertSessionHasNoErrors();
    expect(stockOf($this->item))->toBe(18.0);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'writeoff', 'warehouse_id' => $this->warehouse->id, 'reason_type' => 'damaged', 'purpose' => 'Terkena air', 'lines' => [['item_id' => $this->item->id, 'quantity' => 4]],
    ])->assertSessionHasNoErrors();
    $writeoff = LogisticDocument::query()->where('type', 'writeoff')->firstOrFail();
    expect($writeoff->status)->toBe('submitted')->and(stockOf($this->item))->toBe(18.0);

    $this->actingAs($this->head)->post(route('logistics.documents.approve', $writeoff), ['note' => 'Disahkan'])->assertSessionHasNoErrors();
    expect($writeoff->fresh()->status)->toBe('posted')->and(stockOf($this->item))->toBe(14.0);
});

test('expired batches are never issued automatically but can be written off', function () {
    receiveStock([['item_id' => $this->reagent->id, 'quantity' => 5, 'batch_no' => 'OLD', 'expiry_date' => now()->addDays(3)->toDateString()]]);
    $this->travel(5)->days();

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'target_warehouse_id' => $this->warehouse2->id, 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('lines.0.quantity');

    $lot = LogisticStockLot::query()->firstOrFail();
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'writeoff', 'warehouse_id' => $this->warehouse->id, 'reason_type' => 'expired', 'purpose' => 'Lewat ED', 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 5, 'lot_id' => $lot->id]],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', LogisticDocument::query()->where('type', 'writeoff')->first()));

    expect(stockOf($this->reagent))->toBe(0.0);
});

test('stock opname freezes the warehouse and posts differences after approval', function () {
    receiveStock([['item_id' => $this->item->id, 'quantity' => 20], ['item_id' => $this->reagent->id, 'quantity' => 5, 'batch_no' => 'B1', 'expiry_date' => now()->addYear()->toDateString()]]);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), ['type' => 'opname', 'warehouse_id' => $this->warehouse->id])->assertSessionHasNoErrors();
    $opname = LogisticDocument::query()->where('type', 'opname')->firstOrFail();
    expect($opname->status)->toBe('counting')->and($opname->lines()->count())->toBe(2);

    // Gudang dibekukan selama opname.
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'vendor_return', 'warehouse_id' => $this->warehouse->id, 'vendor_id' => $this->vendor->id, 'purpose' => 'x', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('warehouse_id');
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), ['type' => 'opname', 'warehouse_id' => $this->warehouse->id])->assertSessionHasErrors('warehouse_id');

    [$paper, $reagent] = $opname->lines()->orderBy('logistic_item_id')->get()->sortBy(fn ($line) => $line->logistic_item_id === $this->item->id ? 0 : 1)->values()->all();
    $this->actingAs($this->clerk)->post(route('logistics.documents.count', $opname), [
        'counts' => [$paper->id => ['counted' => 18], $reagent->id => ['counted' => 5]],
        'found' => [['item_id' => $this->reagent->id, 'counted' => 2, 'batch_no' => 'B9', 'expiry_date' => now()->addMonths(6)->toDateString(), 'note' => 'Ditemukan di rak belakang']],
        'submit' => true,
    ])->assertSessionHasErrors('counts');

    $this->actingAs($this->clerk)->post(route('logistics.documents.count', $opname), [
        'counts' => [$paper->id => ['counted' => 18, 'note' => 'Selisih tidak diketahui, diselidiki']], 'submit' => true,
    ])->assertSessionHasNoErrors();
    expect($opname->fresh()->status)->toBe('submitted');

    $this->actingAs($this->clerk)->post(route('logistics.documents.approve', $opname))->assertForbidden();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $opname))->assertSessionHasNoErrors();

    expect($opname->fresh()->status)->toBe('posted')
        ->and(stockOf($this->item))->toBe(18.0)
        ->and(stockOf($this->reagent))->toBe(7.0)
        ->and(LogisticMovement::query()->where('type', 'opname')->count())->toBe(2);

    // Setelah opname, transaksi gudang kembali dapat dilakukan.
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'vendor_return', 'warehouse_id' => $this->warehouse->id, 'vendor_id' => $this->vendor->id, 'purpose' => 'x', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
});

test('posted documents are reversed, never deleted, and reversal cannot drive stock negative', function () {
    $receipt = receiveStock([['item_id' => $this->item->id, 'quantity' => 10]]);
    $movement = LogisticMovement::query()->firstOrFail();

    expect(fn () => $movement->update(['quantity' => 99]))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class)
        ->and(fn () => $receipt->delete())->toThrow(LogicException::class);

    $staff = User::factory()->create();
    $this->actingAs($staff)->post(route('logistics.documents.store'), ['type' => 'issue_request', 'purpose' => 'ATK', 'lines' => [['item_id' => $this->item->id, 'quantity' => 8]]]);
    $issue = LogisticDocument::query()->where('type', 'issue_request')->firstOrFail();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $issue));
    $this->actingAs($this->clerk)->post(route('logistics.documents.prepare', $issue), ['warehouse_id' => $this->warehouse->id, 'picks' => [$issue->lines()->first()->id => ['quantity' => 8]]]);

    $this->actingAs($this->clerk)->post(route('logistics.documents.reverse', $receipt), ['reason' => 'Salah input'])->assertForbidden();
    $this->actingAs($this->head)->post(route('logistics.documents.reverse', $receipt), ['reason' => 'Salah input'])->assertSessionHasErrors('lines');
    expect($receipt->fresh()->status)->toBe('posted')->and(stockOf($this->item))->toBe(2.0);

    $this->actingAs($this->head)->post(route('logistics.documents.reverse', $issue), ['reason' => 'Barang dikembalikan utuh'])->assertSessionHasNoErrors();
    expect($issue->fresh()->status)->toBe('reversed')->and(stockOf($this->item))->toBe(10.0)
        ->and(LogisticMovement::query()->where('type', 'reversal')->count())->toBe(1);

    $this->actingAs($this->head)->post(route('logistics.documents.reverse', $receipt), ['reason' => 'Salah input'])->assertSessionHasNoErrors();
    expect(stockOf($this->item))->toBe(0.0)->and($receipt->fresh()->status)->toBe('reversed');
});

test('serial-numbered items are one unit per line and a serial cannot be stocked twice', function () {
    $this->item->update(['track_serial' => true]);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 2, 'serial_no' => 'SN1']],
    ])->assertSessionHasErrors('lines.0.quantity');

    receiveStock([['item_id' => $this->item->id, 'quantity' => 1, 'serial_no' => 'SN1']]);
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 1, 'serial_no' => 'SN1']],
    ]);
    $second = LogisticDocument::query()->where('type', 'goods_receipt')->latest('id')->firstOrFail();
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $second), ['results' => [$second->lines()->first()->id => ['accepted' => 1, 'rejected' => 0]]])
        ->assertSessionHasErrors('lines');

    expect(stockOf($this->item))->toBe(1.0);
});
