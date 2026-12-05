<?php

use App\Models\AuditLog;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->withPermissions('donors.view', 'donors.merge')->create();
});

test('merging moves history to the primary donor and archives the secondary', function () {
    $primary = Donor::factory()->withoutIdentity()->create(['phone' => null, 'city' => null]);
    $secondary = Donor::factory()->create(['phone' => '081200000000', 'city' => 'Kota Baubau']);
    $screening = DonorScreening::factory()->for($secondary)->create();
    Donation::factory()->create(['screening_id' => $screening->id, 'donor_id' => $secondary->id, 'started_at' => now()->subDay()]);

    $this->actingAs($this->admin)->post(route('donors.merge.store', $primary), [
        'secondary_id' => $secondary->id,
        'fields' => ['identity_number', 'phone', 'city'],
        'reason' => 'Pendonor terdaftar dua kali saat kegiatan mobil unit.',
    ])->assertRedirect(route('donors.show', $primary))->assertSessionHasNoErrors();

    $primary->refresh();
    $secondary = Donor::withTrashed()->find($secondary->id);

    expect($primary->screenings()->count())->toBe(1)
        ->and($primary->donations()->count())->toBe(1)
        ->and($primary->donation_count)->toBe(1)
        ->and($primary->identity_number)->not->toBeNull()
        ->and($primary->phone)->toBe('081200000000')
        ->and($secondary->merged_into_id)->toBe($primary->id)
        ->and($secondary->trashed())->toBeTrue()
        ->and($secondary->identity_number)->toBeNull();

    $audit = AuditLog::query()->where('event', 'donors.merged')->firstOrFail();
    expect($audit->reason)->toContain('dua kali')
        ->and($audit->metadata['moved'])->toBe(['screenings' => 1, 'donations' => 1]);
});

test('donors with different identity numbers cannot be merged', function () {
    $primary = Donor::factory()->create();
    $secondary = Donor::factory()->create();

    $this->actingAs($this->admin)->post(route('donors.merge.store', $primary), [
        'secondary_id' => $secondary->id,
        'reason' => 'Mencoba menggabungkan dua orang berbeda.',
    ])->assertSessionHasErrors('secondary_id');

    expect($secondary->fresh()->merged_into_id)->toBeNull();
});

test('merge requires a reason and permission', function () {
    $primary = Donor::factory()->withoutIdentity()->create();
    $secondary = Donor::factory()->withoutIdentity()->create();

    $this->actingAs($this->admin)->post(route('donors.merge.store', $primary), ['secondary_id' => $secondary->id, 'reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs(User::factory()->withPermissions('donors.view', 'donors.update')->create())
        ->post(route('donors.merge.store', $primary), ['secondary_id' => $secondary->id, 'reason' => 'Alasan yang cukup panjang.'])
        ->assertForbidden();
});

test('a donor cannot be merged with itself or twice', function () {
    $primary = Donor::factory()->withoutIdentity()->create();
    $merged = Donor::factory()->withoutIdentity()->create(['merged_into_id' => $primary->id]);

    $this->actingAs($this->admin)->post(route('donors.merge.store', $primary), ['secondary_id' => $primary->id, 'reason' => 'Alasan yang cukup panjang.'])
        ->assertSessionHasErrors('secondary_id');
    $this->actingAs($this->admin)->post(route('donors.merge.store', $primary), ['secondary_id' => $merged->id, 'reason' => 'Alasan yang cukup panjang.'])
        ->assertSessionHasErrors('secondary_id');
});

test('opening a merged donor redirects to the primary record', function () {
    $primary = Donor::factory()->create();
    $merged = Donor::factory()->withoutIdentity()->create(['merged_into_id' => $primary->id]);

    $this->actingAs($this->admin)->get(route('donors.show', $merged))->assertRedirect(route('donors.show', $primary));
});
