<?php

use App\Models\LogisticDocument;
use App\Models\LogisticMovement;
use App\Models\User;

require_once __DIR__.'/helpers.php';

beforeEach(fn () => logisticsSetup());

test('purchase requests need approval by someone other than the requester', function () {
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'purchase_request', 'purpose' => 'Stok bulan Desember', 'lines' => [['item_id' => $this->item->id, 'quantity' => 20, 'unit_price' => 55000]],
    ])->assertSessionHasNoErrors();
    $request = LogisticDocument::query()->firstOrFail();

    expect($request->status)->toBe('submitted')->and($request->number)->toStartWith('PP')->and((float) $request->total_amount)->toBe(1100000.0);

    // Pemohon yang juga berwenang menyetujui tetap tidak boleh menyetujui permintaannya sendiri.
    $both = User::factory()->withPermissions('purchase-requests.view', 'purchase-requests.create', 'purchase-requests.approve')->create();
    $this->actingAs($both)->post(route('logistics.documents.store'), ['type' => 'purchase_request', 'purpose' => 'ATK', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]]]);
    $own = LogisticDocument::query()->latest('id')->firstOrFail();
    $this->actingAs($both)->post(route('logistics.documents.approve', $own))->assertSessionHasErrors('status');
    expect($own->fresh()->status)->toBe('submitted');

    $this->actingAs($this->head)->post(route('logistics.documents.approve', $request), ['note' => 'Setuju'])->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('approved')->and($request->fresh()->approved_by)->toBe($this->head->id);
});

test('purchase order from an approved request, then partial and complete receipts', function () {
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'purchase_request', 'purpose' => 'Reagen', 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 10]],
    ]);
    $request = LogisticDocument::query()->firstOrFail();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $request));

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'purchase_order', 'parent_id' => $request->id, 'vendor_id' => $this->vendor->id,
        'lines' => [['item_id' => $this->reagent->id, 'quantity' => 10, 'unit_price' => 150000, 'tax_percent' => 11]],
    ])->assertSessionHasNoErrors();
    $order = LogisticDocument::query()->where('type', 'purchase_order')->firstOrFail();
    expect($order->status)->toBe('draft')->and((float) $order->total_amount)->toBe(1665000.0);

    $this->actingAs($this->clerk)->post(route('logistics.documents.issue-order', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe('issued')->and($request->fresh()->status)->toBe('ordered');

    $poLine = $order->lines()->first();
    $receiptPayload = fn (float $qty, string $batch) => [
        'type' => 'goods_receipt', 'parent_id' => $order->id, 'warehouse_id' => $this->warehouse->id,
        'lines' => [['item_id' => $this->reagent->id, 'source_line_id' => $poLine->id, 'quantity' => $qty, 'batch_no' => $batch, 'expiry_date' => now()->addYear()->toDateString(), 'unit_price' => 150000]],
    ];

    // Melebihi sisa pesanan ditolak.
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), $receiptPayload(11, 'B1'))->assertSessionHasErrors('lines.0.quantity');

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), $receiptPayload(6, 'B1'))->assertSessionHasNoErrors();
    $first = LogisticDocument::query()->where('type', 'goods_receipt')->latest('id')->firstOrFail();
    expect($first->status)->toBe('inspection')->and(stockOf($this->reagent))->toBe(0.0);

    $line = $first->lines()->first();
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $first), ['results' => [$line->id => ['accepted' => 5, 'rejected' => 1, 'reason' => 'Kemasan bocor']]])->assertSessionHasNoErrors();

    expect($first->fresh()->status)->toBe('posted')
        ->and($first->fresh()->receipt_result)->toBe('partial')
        ->and((float) $first->fresh()->total_amount)->toBe(750000.0)
        ->and(stockOf($this->reagent))->toBe(5.0)
        ->and($order->fresh()->status)->toBe('partial');

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), $receiptPayload(5, 'B2'))->assertSessionHasNoErrors();
    $second = LogisticDocument::query()->where('type', 'goods_receipt')->latest('id')->firstOrFail();
    $line = $second->lines()->first();
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $second), ['results' => [$line->id => ['accepted' => 5, 'rejected' => 0]]]);

    expect($second->fresh()->receipt_result)->toBe('full')
        ->and($order->fresh()->status)->toBe('completed')
        ->and(stockOf($this->reagent))->toBe(10.0)
        ->and(LogisticMovement::query()->where('type', 'goods_receipt')->count())->toBe(2);
});

test('receiving requires batch and expiry for tracked items and inspection by another officer', function () {
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 5]],
    ])->assertSessionHasErrors(['lines.0.batch_no', 'lines.0.expiry_date']);

    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 5]],
    ])->assertSessionHasNoErrors();
    $receipt = LogisticDocument::query()->firstOrFail();
    $line = $receipt->lines()->first();

    $inspector = User::factory()->withPermissions('goods-receipts.view', 'goods-receipts.create', 'goods-receipts.approve')->create();
    $this->actingAs($inspector)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 2]],
    ]);
    $own = LogisticDocument::query()->latest('id')->firstOrFail();
    $this->actingAs($inspector)->post(route('logistics.documents.inspect', $own), ['results' => [$own->lines()->first()->id => ['accepted' => 2, 'rejected' => 0]]])
        ->assertSessionHasErrors('status');

    // Jumlah diterima + ditolak harus sama dengan yang datang; penolakan wajib beralasan.
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $receipt), ['results' => [$line->id => ['accepted' => 3, 'rejected' => 1]]])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $receipt), ['results' => [$line->id => ['accepted' => 0, 'rejected' => 5]]])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('logistics.documents.inspect', $receipt), ['results' => [$line->id => ['accepted' => 0, 'rejected' => 5, 'reason' => 'Spesifikasi tidak sesuai']]])->assertSessionHasNoErrors();

    expect($receipt->fresh()->status)->toBe('rejected')->and($receipt->fresh()->receipt_result)->toBe('rejected')->and(stockOf($this->item))->toBe(0.0);
});

test('separate inspection can be relaxed in settings', function () {
    config(['udd.logistics.separate_inspection' => false]);
    $user = User::factory()->withPermissions('goods-receipts.view', 'goods-receipts.create', 'goods-receipts.approve')->create();
    $this->actingAs($user)->post(route('logistics.documents.store'), [
        'type' => 'goods_receipt', 'vendor_id' => $this->vendor->id, 'warehouse_id' => $this->warehouse->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 2]],
    ]);
    $receipt = LogisticDocument::query()->firstOrFail();
    $this->actingAs($user)->post(route('logistics.documents.inspect', $receipt), ['results' => [$receipt->lines()->first()->id => ['accepted' => 2, 'rejected' => 0]]])->assertSessionHasNoErrors();

    expect(stockOf($this->item))->toBe(2.0);
});
