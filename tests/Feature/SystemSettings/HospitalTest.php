<?php

use App\Models\AuditLog;
use App\Models\Hospital;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('hospitals can be listed and filtered', function () {
    Hospital::factory()->create(['name' => 'RSUD Palagimata', 'facility_type' => 'hospital']);
    Hospital::factory()->create(['name' => 'Klinik Pratama', 'facility_type' => 'clinic', 'is_active' => false]);

    $this->actingAs(User::factory()->withPermissions('hospitals.view')->create())
        ->get(route('settings.hospitals.index', ['facility_type' => 'clinic']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings-admin/hospitals')
            ->has('records.data', 1)
            ->where('records.data.0.name', 'Klinik Pratama')
            ->where('can.create', false));
});

test('hospitals can be created, updated and archived with audit', function () {
    $admin = User::factory()->withPermissions('hospitals.create', 'hospitals.update', 'hospitals.delete')->create();

    $this->actingAs($admin)->post(route('settings.hospitals.store'), [
        'code' => 'rsud-bb', 'name' => 'RSUD Kota Baubau', 'facility_type' => 'hospital', 'email' => 'rsud@example.test', 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $hospital = Hospital::query()->where('code', 'RSUD-BB')->firstOrFail();

    $this->actingAs($admin)->put(route('settings.hospitals.update', $hospital), [
        'code' => 'RSUD-BB', 'name' => 'RSUD Palagimata', 'facility_type' => 'hospital', 'is_active' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('settings.hospitals.destroy', $hospital))->assertSessionHasNoErrors();

    expect($hospital->fresh()->name)->toBe('RSUD Palagimata')
        ->and($hospital->fresh()->trashed())->toBeTrue()
        ->and(AuditLog::query()->whereIn('event', ['hospitals.created', 'hospitals.updated', 'hospitals.deleted'])->count())->toBe(3);
});

test('hospital code and name must be unique and type valid', function () {
    $admin = User::factory()->withPermissions('hospitals.create')->create();
    Hospital::factory()->create(['code' => 'RS-001', 'name' => 'RS Satu']);

    $this->actingAs($admin)->post(route('settings.hospitals.store'), [
        'code' => 'RS-001', 'name' => 'RS Satu', 'facility_type' => 'spaceship', 'email' => 'bukan-email',
    ])->assertSessionHasErrors(['code', 'name', 'facility_type', 'email']);
});

test('csv export follows table filters and is audited', function () {
    Hospital::factory()->create(['name' => 'RS Aktif', 'is_active' => true]);
    Hospital::factory()->create(['name' => 'RS Lama', 'is_active' => false]);

    $response = $this->actingAs(User::factory()->withPermissions('hospitals.export')->create())
        ->get(route('settings.hospitals.export', ['status' => 'active']));

    $response->assertOk()->assertDownload('fasilitas-kesehatan.csv');
    $content = $response->streamedContent();

    expect($content)->toContain('RS Aktif')->not->toContain('RS Lama')
        ->and(AuditLog::query()->where('event', 'hospitals.exported')->exists())->toBeTrue();
});

test('export requires the export permission', function () {
    $this->actingAs(User::factory()->withPermissions('hospitals.view')->create())
        ->get(route('settings.hospitals.export'))->assertForbidden();
});
