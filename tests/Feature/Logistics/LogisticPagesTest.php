<?php

use App\Models\Asset;
use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Logistics\LogisticsOverview;
use App\Services\Settings\ApplyRuntimeSettings;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    logisticsSetup();
    $this->admin = User::factory()->withPermissions(...collect(config('permissions.resources'))
        ->only(['logistic-masters', 'logistic-stock', 'purchase-requests', 'purchase-orders', 'goods-receipts', 'issue-requests', 'logistic-transactions', 'stock-writeoffs', 'stock-opnames', 'assets', 'logistic-settings'])
        ->flatMap(fn (array $resource, string $name) => collect($resource['actions'])->map(fn (string $action) => "{$name}.{$action}"))->values()->all())->create();
});

test('every logistics page renders for an authorised user', function () {
    receiveStock([['item_id' => $this->reagent->id, 'quantity' => 5, 'batch_no' => 'B1', 'expiry_date' => now()->addDays(20)->toDateString()]]);
    $receipt = LogisticDocument::query()->firstOrFail();
    $this->actingAs($this->admin)->post(route('logistics.documents.store'), ['type' => 'opname', 'warehouse_id' => $this->warehouse2->id]);
    $opname = LogisticDocument::query()->where('type', 'opname')->firstOrFail();
    $this->actingAs($this->admin)->post(route('logistics.assets.store'), ['name' => 'Blood bank refrigerator', 'condition' => 'good', 'next_maintenance_at' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
    $asset = Asset::query()->firstOrFail();

    $pages = [
        [route('logistics.dashboard'), 'logistics/dashboard'],
        [route('logistics.stock.index'), 'logistics/stock'],
        [route('logistics.stock.index', ['view' => 'lots', 'expiry' => 'expiring']), 'logistics/stock'],
        [route('logistics.card', ['item_id' => $this->reagent->id]), 'logistics/card'],
        [route('logistics.documents.index', ['type' => 'goods_receipt']), 'logistics/documents/index'],
        [route('logistics.documents.show', $receipt), 'logistics/documents/show'],
        [route('logistics.documents.show', $opname), 'logistics/documents/show'],
        [route('logistics.documents.print', $receipt), 'logistics/documents/print'],
        [route('logistics.assets.index'), 'logistics/assets/index'],
        [route('logistics.assets.show', $asset), 'logistics/assets/show'],
        [route('logistics.masters.index', 'items'), 'logistics/masters'],
        [route('logistics.masters.index', 'vendors'), 'logistics/masters'],
        [route('logistics.masters.index', 'warehouses'), 'logistics/masters'],
        [route('settings.logistics.index'), 'settings-admin/logistics'],
    ];

    foreach (array_keys(config('logistics.types')) as $type) {
        $pages[] = [route('logistics.documents.create', ['type' => $type]), 'logistics/documents/form'];
    }

    foreach (['receipts', 'issues', 'vendors', 'opname'] as $tab) {
        $pages[] = [route('logistics.reports.index', ['tab' => $tab]), 'logistics/reports'];
    }

    foreach ($pages as [$url, $component]) {
        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
    }

    $this->actingAs($this->admin)->get(route('logistics.dashboard'))->assertInertia(fn ($page) => $page->where('alerts.expiring', 1)->where('alerts.maintenance_due', 1)->where('queues.opnames', 1));
    $this->actingAs($this->admin)->get(route('logistics.card', ['item_id' => $this->reagent->id]))->assertInertia(fn ($page) => $page->where('closing', 5)->where('movements.data.0.balance', 5));
});

test('exports follow permissions and filters', function () {
    receiveStock([['item_id' => $this->item->id, 'quantity' => 12]]);

    $csv = $this->actingAs($this->admin)->get(route('logistics.stock.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('Kertas HVS')->toContain('12');

    $register = $this->actingAs($this->admin)->get(route('logistics.documents.export', ['type' => 'goods_receipt']))->streamedContent();
    expect($register)->toContain('TB');

    $report = $this->actingAs($this->admin)->get(route('logistics.reports.export', ['tab' => 'receipts']))->streamedContent();
    expect($report)->toContain('Kertas HVS');
    $this->actingAs($this->admin)->get(route('logistics.card.export', ['item_id' => $this->item->id]))->assertOk();

    $viewer = User::factory()->withPermissions('logistic-stock.view')->create();
    $this->actingAs($viewer)->get(route('logistics.stock.export'))->assertForbidden();
    $this->actingAs($viewer)->get(route('logistics.reports.export'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('logistics.stock.index'))->assertForbidden();
});

test('items in use cannot be deleted or change their tracking rules', function () {
    receiveStock([['item_id' => $this->item->id, 'quantity' => 1]]);
    $unit = ReferenceItem::query()->ofType('logistic-units')->firstOrFail();

    $this->actingAs($this->admin)->post(route('logistics.masters.store', 'items'), [
        'code' => 'apd-01', 'name' => 'Masker bedah', 'unit_id' => $unit->id, 'min_stock' => 50, 'max_stock' => 10,
    ])->assertSessionHasErrors('max_stock');
    $this->actingAs($this->admin)->post(route('logistics.masters.store', 'items'), [
        'code' => 'apd-01', 'name' => 'Masker bedah', 'unit_id' => $unit->id, 'min_stock' => 50, 'track_expiry' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect(LogisticItem::query()->where('code', 'APD-01')->first()->track_expiry)->toBeTrue();

    $this->actingAs($this->admin)->delete(route('logistics.masters.destroy', ['items', $this->item->id]))->assertSessionHasErrors('delete');
    $this->actingAs($this->admin)->put(route('logistics.masters.update', ['items', $this->item->id]), [
        'code' => $this->item->code, 'name' => 'Kertas HVS A4', 'unit_id' => $unit->id, 'min_stock' => 10, 'track_batch' => true, 'is_active' => true,
    ])->assertSessionHasErrors('track_batch');

    $this->actingAs($this->admin)->delete(route('logistics.masters.destroy', ['warehouses', $this->warehouse->id]))->assertSessionHasErrors('delete');
    $this->actingAs($this->admin)->delete(route('logistics.masters.destroy', ['vendors', $this->vendor->id]))->assertSessionHasErrors('delete');

    $viewer = User::factory()->withPermissions('logistic-masters.view')->create();
    $this->actingAs($viewer)->post(route('logistics.masters.store', 'vendors'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
});

test('assets track maintenance, loans and disposal with history', function () {
    $this->actingAs($this->admin)->post(route('logistics.assets.store'), ['name' => 'Centrifuge', 'serial_no' => 'CF-77', 'condition' => 'good'])->assertSessionHasNoErrors();
    $asset = Asset::query()->firstOrFail();
    expect($asset->code)->toStartWith('AST');

    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), ['type' => 'loan', 'event_date' => today()->toDateString()])->assertSessionHasErrors('borrower');
    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), [
        'type' => 'loan', 'event_date' => today()->toDateString(), 'borrower' => 'Unit MU', 'due_at' => today()->addDays(2)->toDateString(),
    ])->assertSessionHasNoErrors();
    expect($asset->fresh()->status)->toBe('loaned');

    $this->travel(3)->days();
    expect(app(LogisticsOverview::class)->alerts()['loans_overdue'])->toBe(1);

    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), ['type' => 'return', 'event_date' => today()->toDateString(), 'condition' => 'minor_damage'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), [
        'type' => 'calibration', 'event_date' => today()->toDateString(), 'cost' => 750000, 'next_due_at' => today()->addYear()->toDateString(), 'vendor_id' => $this->vendor->id,
    ])->assertSessionHasNoErrors();

    $fresh = $asset->fresh();
    expect($fresh->status)->toBe('available')->and($fresh->condition)->toBe('minor_damage')->and($fresh->next_maintenance_at->toDateString())->toBe(today()->addYear()->toDateString());

    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), ['type' => 'disposal', 'event_date' => today()->toDateString()])->assertSessionHasErrors('description');
    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), ['type' => 'disposal', 'event_date' => today()->toDateString(), 'description' => 'Rusak berat, BA penghapusan'])->assertSessionHasNoErrors();
    expect($asset->fresh()->status)->toBe('disposed')->and($asset->events()->count())->toBe(5);

    $this->actingAs($this->admin)->post(route('logistics.assets.events.store', $asset), ['type' => 'repair', 'event_date' => today()->toDateString()])->assertSessionHasErrors('type');
});

test('logistics settings are validated, applied and default masters load once', function () {
    $this->actingAs($this->admin)->put(route('settings.logistics.update'), ['expiry_warning_days' => 0, 'maintenance_warning_days' => 7, 'emergency_approval_hours' => 12])->assertSessionHasErrors('expiry_warning_days');
    $this->actingAs($this->admin)->put(route('settings.logistics.update'), ['expiry_warning_days' => 30, 'maintenance_warning_days' => 7, 'emergency_approval_hours' => 12, 'separate_inspection' => false])->assertSessionHasNoErrors();
    app(ApplyRuntimeSettings::class)->apply();

    expect(config('udd.logistics.expiry_warning_days'))->toBe(30)->and(config('udd.logistics.separate_inspection'))->toBeFalse();

    $this->actingAs($this->admin)->post(route('settings.logistics.defaults'))->assertSessionHas('success');
    $count = ReferenceItem::query()->whereIn('type', ['logistic-categories', 'logistic-units'])->count();
    $this->actingAs($this->admin)->post(route('settings.logistics.defaults'));
    expect(ReferenceItem::query()->whereIn('type', ['logistic-categories', 'logistic-units'])->count())->toBe($count)->and($count)->toBeGreaterThan(15);
});

test('staff without logistics permissions only see and print their own requests', function () {
    $staff = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($staff)->post(route('logistics.documents.store'), ['type' => 'issue_request', 'purpose' => 'ATK', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]]]);
    $request = LogisticDocument::query()->firstOrFail();

    $this->actingAs($staff)->get(route('logistics.documents.index', ['type' => 'issue_request']))->assertInertia(fn ($page) => $page->where('records.total', 1)->where('can.view_all', false));
    $this->actingAs($staff)->get(route('logistics.documents.print', $request))->assertOk();
    $this->actingAs($other)->get(route('logistics.documents.show', $request))->assertNotFound();
    $this->actingAs($other)->get(route('logistics.documents.index', ['type' => 'issue_request']))->assertInertia(fn ($page) => $page->where('records.total', 0));
    $this->actingAs($staff)->get(route('logistics.documents.create', ['type' => 'goods_receipt']))->assertForbidden();
});
