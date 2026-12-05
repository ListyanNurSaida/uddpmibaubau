<?php

use App\Actions\Collection\RecordDonation;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Enums\StockLevel;
use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\DonorScreening;
use App\Models\Employee;
use App\Models\LabTest;
use App\Models\ReferenceItem;
use App\Models\Setting;
use App\Models\StockThreshold;
use App\Models\StorageTemperatureLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('lab and stock pages render for authorised users', function (string $route, Closure $params, string $component, string $permission) {
    $this->actingAs(User::factory()->withPermissions($permission)->create())
        ->get(route($route, $params()))
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    'lab' => ['lab.index', fn () => [], 'lab/index', 'lab-results.view'],
    'input lab' => ['lab.tests.create', fn () => [BloodUnit::factory()->create()], 'lab/create', 'lab-results.create'],
    'hasil lab' => ['lab.tests.show', fn () => [LabTest::factory()->create()], 'lab/show', 'lab-results.view'],
    'parameter lab' => ['settings.lab-parameters.index', fn () => [], 'settings-admin/lab-parameters', 'lab-settings.view'],
    'dashboard stok' => ['stock.dashboard', fn () => [], 'stock/dashboard', 'blood-stock.view'],
    'daftar kantong' => ['stock.components.index', fn () => [], 'stock/components', 'blood-stock.view'],
    'detail kantong' => ['stock.components.show', fn () => [BloodComponent::factory()->create()], 'stock/component-show', 'blood-stock.view'],
    'pengolahan' => ['stock.processing.index', fn () => [], 'stock/processing-index', 'blood-processing.create'],
    'olah kantong' => ['stock.processing.create', fn () => [BloodUnit::factory()->create()], 'stock/process', 'blood-processing.create'],
    'kartu stok' => ['stock.card', fn () => [], 'stock/card', 'blood-stock.view'],
    'penyesuaian' => ['stock.adjustments.index', fn () => [], 'stock/adjustments', 'stock-adjustments.view'],
    'suhu' => ['stock.temperatures.index', fn () => [], 'stock/temperatures', 'blood-stock.view'],
    'pengaturan stok' => ['settings.stock.index', fn () => [], 'settings-admin/stock', 'stock-settings.view'],
]);

test('a completed donation creates a blood unit for the lab worklist', function () {
    $screening = DonorScreening::factory()->create();
    $bag = ReferenceItem::factory()->create(['type' => 'bag-types', 'code' => 'D350', 'name' => 'Double 350']);

    $donation = app(RecordDonation::class)->handle($screening, [
        'bag_type_id' => $bag->id, 'status' => 'completed', 'volume_ml' => 350, 'started_at' => now()->subMinutes(10), 'ended_at' => now(),
        'location_type' => 'in_house', 'collector_id' => Employee::factory()->create()->id,
    ], User::factory()->create());

    expect($donation->bloodUnit)->not->toBeNull()
        ->and($donation->bloodUnit->bag_number)->toBe($donation->bag_number)
        ->and($donation->bloodUnit->lab_status)->toBe('pending');

    $this->actingAs(User::factory()->withPermissions('lab-results.view')->create())
        ->get(route('lab.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.bag_number', $donation->bag_number));
});

test('a donation whose bag was processed can no longer be voided', function () {
    $component = BloodComponent::factory()->create();
    $donation = $component->unit->donation;

    $this->actingAs(User::factory()->withPermissions('donations.void')->create())
        ->post(route('donations.void', $donation), ['reason' => 'Salah input pendonor saat kegiatan.'])
        ->assertSessionHasErrors('reason');

    expect($donation->fresh()->status)->toBe('completed');
});

test('stock card shows opening balance and a running balance', function () {
    $old = BloodComponent::factory()->create(['produced_at' => now()->subMonths(2), 'component_number' => 'OLD-PRC']);
    BloodComponent::factory()->create(['produced_at' => now()->subDays(2), 'component_number' => 'NEW-PRC']);
    $type = $old->component_type_id;

    $this->actingAs(User::factory()->withPermissions('blood-stock.view')->create())
        ->get(route('stock.card', ['component_type_id' => $type, 'from' => now()->subWeek()->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->where('opening', 1)->has('rows', 1)->where('rows.0.balance', 2)->where('closing', 2));
});

test('public stock only counts released, unexpired, public component types without bag numbers', function () {
    $prc = ReferenceItem::factory()->create(['type' => 'blood-components', 'code' => 'PRCX', 'name' => 'PRC', 'attributes' => ['show_public' => 'yes']]);
    $internal = ReferenceItem::factory()->create(['type' => 'blood-components', 'code' => 'INT', 'name' => 'Internal', 'attributes' => ['show_public' => 'no']]);

    BloodComponent::factory()->released()->count(3)->sequence(fn ($s) => ['component_number' => "A-{$s->index}"])->create(['component_type_id' => $prc->id, 'abo' => 'A']);
    BloodComponent::factory()->create(['component_type_id' => $prc->id, 'abo' => 'A', 'component_number' => 'A-Q']);
    BloodComponent::factory()->released()->create(['component_type_id' => $prc->id, 'abo' => 'A', 'component_number' => 'A-EXP', 'expires_at' => now()->subHour()]);
    BloodComponent::factory()->released()->create(['component_type_id' => $internal->id, 'abo' => 'A', 'component_number' => 'A-INT']);
    StockThreshold::query()->create(['component_type_id' => null, 'abo' => 'A', 'critical_below' => 2, 'low_below' => 5]);

    $summary = app(PublicBloodStockProvider::class)->summary();
    $groupA = collect($summary->groups)->firstWhere('bloodGroup', 'A');

    expect($groupA->totalBags)->toBe(3)
        ->and($groupA->components)->toBe(['PRCX' => 3])
        ->and($groupA->level)->toBe(StockLevel::Low)
        ->and(collect($summary->groups)->firstWhere('bloodGroup', 'B')->level)->toBe(StockLevel::Available)
        ->and($summary->updatedAt)->not->toBeNull();

    $this->get(route('home'))->assertOk()->assertSee('3 Kantong')->assertDontSee('A-0')->assertDontSee('A-INT');

    config(['udd.stock.public_enabled' => false]);
    expect(app(PublicBloodStockProvider::class)->summary()->isEmpty())->toBeTrue();
});

test('stock settings and thresholds are validated and audited', function () {
    $admin = User::factory()->withPermissions('stock-settings.view', 'stock-settings.update')->create();

    $this->actingAs($admin)->put(route('settings.stock.update'), ['near_expiry_days' => 5, 'picking_policy' => 'lifo'])->assertSessionHasErrors('picking_policy');
    $this->actingAs($admin)->put(route('settings.stock.update'), ['near_expiry_days' => 5, 'picking_policy' => 'fifo', 'public_enabled' => false])->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('settings.stock.thresholds.store'), ['abo' => 'O', 'critical_below' => 10, 'low_below' => 5])->assertSessionHasErrors('low_below');
    $this->actingAs($admin)->post(route('settings.stock.thresholds.store'), ['abo' => 'O', 'critical_below' => 5, 'low_below' => 10])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('settings.stock.thresholds.store'), ['abo' => 'O', 'critical_below' => 6, 'low_below' => 12])->assertSessionHasNoErrors();

    expect(StockThreshold::query()->count())->toBe(1)
        ->and(StockThreshold::query()->first()->critical_below)->toBe(6)
        ->and(Setting::query()->where('key', 'udd.stock.picking_policy')->value('value'))->toBe('fifo');
});

test('out of range temperatures require an action and are flagged', function () {
    $fridge = ReferenceItem::factory()->create(['type' => 'storage-locations', 'code' => 'K1', 'name' => 'Kulkas 1', 'attributes' => ['temp_min' => 2, 'temp_max' => 6]]);
    $officer = User::factory()->withPermissions('blood-stock.view', 'blood-stock.create')->create();

    $this->actingAs($officer)->post(route('stock.temperatures.store'), ['storage_location_id' => $fridge->id, 'temperature' => 9.5])->assertSessionHasErrors('action_taken');
    $this->actingAs($officer)->post(route('stock.temperatures.store'), ['storage_location_id' => $fridge->id, 'temperature' => 9.5, 'action_taken' => 'Kantong dipindah ke kulkas cadangan'])->assertSessionHasNoErrors();
    $this->actingAs($officer)->post(route('stock.temperatures.store'), ['storage_location_id' => $fridge->id, 'temperature' => 4])->assertSessionHasNoErrors();

    expect(StorageTemperatureLog::query()->where('out_of_range', true)->count())->toBe(1)
        ->and(StorageTemperatureLog::query()->count())->toBe(2);
});
