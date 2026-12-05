<?php

use App\Models\BloodComponent;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->requester = User::factory()->withPermissions('stock-adjustments.view', 'stock-adjustments.create', 'stock-adjustments.approve')->create();
    $this->approver = User::factory()->withPermissions('stock-adjustments.view', 'stock-adjustments.approve', 'stock-adjustments.reject')->create();
    $this->component = BloodComponent::factory()->released()->create();
});

test('adjustments need a reason and evidence', function () {
    $this->actingAs($this->requester)->post(route('stock.adjustments.store', $this->component), ['direction' => 'out', 'reason' => 'Hilang'])
        ->assertSessionHasErrors(['reason', 'evidence']);
});

test('approved write-off removes stock, and the requester cannot approve', function () {
    $this->actingAs($this->requester)->post(route('stock.adjustments.store', $this->component), [
        'direction' => 'out', 'reason' => 'Tidak ditemukan saat stock opname bulanan.', 'evidence' => UploadedFile::fake()->image('ba.jpg'),
    ])->assertSessionHasNoErrors();
    $adjustment = StockAdjustment::query()->firstOrFail();

    expect($this->component->fresh()->status)->toBe('released');

    $this->actingAs($this->requester)->post(route('stock.adjustments.approve', $adjustment))->assertSessionHasErrors('note');
    $this->actingAs($this->approver)->post(route('stock.adjustments.approve', $adjustment), ['note' => 'Sesuai BA opname'])->assertSessionHasNoErrors();

    $movement = $this->component->movements()->where('type', 'adjust')->first();
    expect($this->component->fresh()->status)->toBe('written_off')
        ->and($movement->quantity)->toBe(-1)
        ->and($movement->approved_by)->toBe($this->approver->id)
        ->and($adjustment->fresh()->status)->toBe('approved');
});

test('a found bag comes back into quarantine after approval', function () {
    $this->actingAs($this->requester)->post(route('stock.adjustments.store', $this->component), ['direction' => 'out', 'reason' => 'Tidak ditemukan saat opname.', 'evidence' => UploadedFile::fake()->image('a.jpg')]);
    $this->actingAs($this->approver)->post(route('stock.adjustments.approve', StockAdjustment::query()->first()));

    $this->actingAs($this->requester)->post(route('stock.adjustments.store', $this->component), ['direction' => 'in', 'reason' => 'Ditemukan di kulkas cadangan.', 'evidence' => UploadedFile::fake()->image('b.jpg')]);
    $this->actingAs($this->approver)->post(route('stock.adjustments.approve', StockAdjustment::query()->latest('id')->first()));

    expect($this->component->fresh()->status)->toBe('quarantine')
        ->and((int) $this->component->movements()->sum('quantity'))->toBe(1);
});

test('rejection keeps the stock unchanged', function () {
    $this->actingAs($this->requester)->post(route('stock.adjustments.store', $this->component), ['direction' => 'out', 'reason' => 'Dugaan hilang saat opname.', 'evidence' => UploadedFile::fake()->image('a.jpg')]);

    $this->actingAs($this->approver)->post(route('stock.adjustments.reject', StockAdjustment::query()->first()), ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->approver)->post(route('stock.adjustments.reject', StockAdjustment::query()->first()), ['note' => 'Kantong ditemukan'])->assertSessionHasNoErrors();

    expect($this->component->fresh()->status)->toBe('released');
});
