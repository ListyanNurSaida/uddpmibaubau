<?php

use App\Actions\Stock\RecordStockMovement;
use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodUnit;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Stock\StockLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    LabParameter::factory()->create();
    $this->officer = User::factory()->withPermissions(
        'blood-stock.view', 'blood-stock.create', 'blood-processing.create', 'blood-release.approve', 'blood-distribution.create', 'blood-disposal.create',
    )->create();
    $this->hospital = Hospital::factory()->create();
    $this->prc = ReferenceItem::factory()->create(['type' => 'blood-components', 'code' => 'PRC', 'name' => 'Packed Red Cells']);
    $this->tc = ReferenceItem::factory()->create(['type' => 'blood-components', 'code' => 'TC', 'name' => 'Trombosit']);
    $this->fridge = ReferenceItem::factory()->create(['type' => 'storage-locations', 'code' => 'BBR', 'name' => 'Kulkas', 'attributes' => ['temp_min' => 2, 'temp_max' => 6]]);
});

test('processing creates quarantined products with a receive movement each', function () {
    $unit = BloodUnit::factory()->create();

    $this->actingAs($this->officer)->post(route('stock.processing.store', $unit), [
        'produced_at' => now()->format('Y-m-d H:i:s'),
        'products' => [
            ['component_type_id' => $this->prc->id, 'volume_ml' => 250, 'expires_at' => now()->addDays(35)->format('Y-m-d H:i'), 'storage_location_id' => $this->fridge->id],
            ['component_type_id' => $this->tc->id, 'volume_ml' => 50, 'expires_at' => now()->addDays(5)->format('Y-m-d H:i'), 'storage_location_id' => $this->fridge->id],
        ],
    ])->assertSessionHasNoErrors();

    $components = $unit->components()->get();

    expect($components)->toHaveCount(2)
        ->and($components->pluck('status')->unique()->all())->toBe(['quarantine'])
        ->and($components->pluck('component_number')->all())->toBe([$unit->bag_number.'-PRC', $unit->bag_number.'-TC'])
        ->and((int) BloodMovement::query()->where('type', 'receive')->sum('quantity'))->toBe(2)
        ->and($unit->fresh()->processing_status)->toBe('processed');

    $this->actingAs($this->officer)->post(route('stock.processing.store', $unit), [
        'produced_at' => now()->format('Y-m-d H:i:s'),
        'products' => [['component_type_id' => $this->prc->id, 'expires_at' => now()->addDays(35)->format('Y-m-d H:i'), 'storage_location_id' => $this->fridge->id]],
    ])->assertSessionHasErrors('products');
});

test('release is blocked until every requirement is met', function () {
    $pending = BloodComponent::factory()->create(['blood_unit_id' => BloodUnit::factory()->create()->id, 'abo' => null, 'rh' => null]);

    $this->actingAs($this->officer)->post(route('stock.components.release', $pending))->assertSessionHasErrors('component');
    expect($pending->fresh()->status)->toBe('quarantine');

    $ready = BloodComponent::factory()->create();
    $this->actingAs($this->officer)->post(route('stock.components.release', $ready))->assertSessionHasNoErrors();

    expect($ready->fresh()->status)->toBe('released')
        ->and($ready->fresh()->released_by)->toBe($this->officer->id);
});

test('release is blocked when no mandatory lab parameter is configured or the product expired', function () {
    $component = BloodComponent::factory()->create();
    LabParameter::query()->update(['required_for_release' => false]);
    $this->actingAs($this->officer)->post(route('stock.components.release', $component))->assertSessionHasErrors('component');

    LabParameter::query()->update(['required_for_release' => true]);
    $expired = BloodComponent::factory()->create(['expires_at' => now()->subMinute(), 'component_number' => 'EXP-1']);
    $this->actingAs($this->officer)->post(route('stock.components.release', $expired))->assertSessionHasErrors('component');
});

test('distribution follows FEFO unless a reason is given', function () {
    $later = BloodComponent::factory()->released()->create(['expires_at' => now()->addDays(20), 'component_number' => 'LATER']);
    $sooner = BloodComponent::factory()->released()->create(['expires_at' => now()->addDays(5), 'component_number' => 'SOONER']);

    $action = app(RecordStockMovement::class);

    expect(fn () => $action->distribute($later->fresh(), $this->hospital->id, null, null, $this->officer))->toThrow(ValidationException::class);

    $action->distribute($later->fresh(), $this->hospital->id, null, 'Permintaan khusus volume', $this->officer);
    $action->distribute($sooner->fresh(), $this->hospital->id, 'SJ-01', null, $this->officer);

    expect($later->fresh()->status)->toBe('distributed')
        ->and($later->movements()->where('type', 'distribute')->first()->reason)->toContain('Permintaan khusus')
        ->and($sooner->fresh()->hospital_id)->toBe($this->hospital->id)
        ->and((int) BloodMovement::query()->where('type', 'distribute')->sum('quantity'))->toBe(-2);
});

test('FIFO policy orders by production date instead', function () {
    config(['udd.stock.picking_policy' => 'fifo']);
    $older = BloodComponent::factory()->released()->create(['produced_at' => now()->subDays(3), 'expires_at' => now()->addDays(30), 'component_number' => 'OLD']);
    BloodComponent::factory()->released()->create(['produced_at' => now()->subDay(), 'expires_at' => now()->addDays(10), 'component_number' => 'NEW']);

    app(RecordStockMovement::class)->distribute($older, $this->hospital->id, null, null, $this->officer);

    expect($older->fresh()->status)->toBe('distributed');
});

test('two transactions cannot distribute the same bag', function () {
    $component = BloodComponent::factory()->released()->create();
    $firstCopy = BloodComponent::query()->find($component->id);
    $secondCopy = BloodComponent::query()->find($component->id);
    $action = app(RecordStockMovement::class);

    $action->distribute($firstCopy, $this->hospital->id, 'SJ-1', null, $this->officer);

    expect(fn () => $action->distribute($secondCopy, Hospital::factory()->create()->id, 'SJ-2', null, $this->officer))->toThrow(ValidationException::class);
    expect(BloodMovement::query()->where('type', 'distribute')->count())->toBe(1)
        ->and($component->fresh()->hospital_id)->toBe($this->hospital->id);
});

test('the guarded update refuses a stale status even inside the ledger', function () {
    $component = BloodComponent::factory()->released()->create();
    $stale = BloodComponent::query()->find($component->id);
    BloodComponent::query()->whereKey($component->id)->update(['status' => 'distributed']);

    expect(fn () => app(StockLedger::class)->move($stale, 'distribute', 'distributed', ['released'], $this->officer))->toThrow(ValidationException::class);
});

test('expired products cannot be distributed', function () {
    $component = BloodComponent::factory()->released()->create(['expires_at' => now()->subHour()]);

    expect(fn () => app(RecordStockMovement::class)->distribute($component, $this->hospital->id, null, null, $this->officer))->toThrow(ValidationException::class);
    expect($component->fresh()->status)->toBe('released');
});

test('returns go back to quarantine and discards leave stock with a reason', function () {
    $component = BloodComponent::factory()->released()->create();
    app(RecordStockMovement::class)->distribute($component, $this->hospital->id, null, null, $this->officer);

    $this->actingAs($this->officer)->post(route('stock.components.return', $component), ['reason' => '', 'storage_location_id' => $this->fridge->id])->assertSessionHasErrors('reason');
    $this->actingAs($this->officer)->post(route('stock.components.return', $component), ['reason' => 'Batal transfusi, rantai dingin terjaga', 'storage_location_id' => $this->fridge->id])->assertSessionHasNoErrors();

    expect($component->fresh()->status)->toBe('quarantine')->and($component->fresh()->released_at)->toBeNull();

    Storage::fake('local');
    $this->actingAs($this->officer)->post(route('stock.components.discard', $component), ['reason' => 'Kantong bocor', 'evidence' => UploadedFile::fake()->create('ba.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();

    $discard = $component->movements()->where('type', 'discard')->first();
    expect($component->fresh()->status)->toBe('discarded')
        ->and($discard->quantity)->toBe(-1)
        ->and($discard->evidence_path)->not->toBeNull()
        ->and((int) $component->movements()->sum('quantity'))->toBe(0);
});

test('transfers change location without changing stock quantity', function () {
    $component = BloodComponent::factory()->create();
    $other = ReferenceItem::factory()->create(['type' => 'storage-locations', 'code' => 'BBR2', 'name' => 'Kulkas 2']);

    $this->actingAs($this->officer)->post(route('stock.components.transfer', $component), ['storage_location_id' => $other->id])->assertSessionHasNoErrors();

    $movement = $component->movements()->where('type', 'transfer')->first();
    expect($component->fresh()->storage_location_id)->toBe($other->id)->and($movement->quantity)->toBe(0)->and($movement->to_location_id)->toBe($other->id);
});

test('the stock ledger cannot be edited or deleted', function () {
    $movement = BloodComponent::factory()->create()->movements()->first();

    expect(fn () => $movement->update(['quantity' => 5]))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);
});

test('expire command marks overdue products through the ledger', function () {
    $overdue = BloodComponent::factory()->released()->create(['expires_at' => now()->subMinute()]);
    $fresh = BloodComponent::factory()->released()->create(['component_number' => 'FRESH']);

    $this->artisan('stock:expire')->assertSuccessful();

    expect($overdue->fresh()->status)->toBe('expired')
        ->and($fresh->fresh()->status)->toBe('released')
        ->and($overdue->movements()->where('type', 'expire')->first()->quantity)->toBe(0);
});
