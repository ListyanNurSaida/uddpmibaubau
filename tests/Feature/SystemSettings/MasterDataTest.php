<?php

use App\Models\AuditLog;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\MasterData\MasterDataCatalog;
use Database\Seeders\MasterDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('seeder only installs non-clinical baseline items and is idempotent', function () {
    $this->seed(MasterDataSeeder::class);
    $this->seed(MasterDataSeeder::class);

    expect(ReferenceItem::query()->ofType('blood-groups')->pluck('code')->sort()->values()->all())->toBe(['A', 'AB', 'B', 'O'])
        ->and(ReferenceItem::query()->ofType('rhesus')->count())->toBe(2)
        ->and(ReferenceItem::query()->ofType('blood-components')->count())->toBe(0)
        ->and(ReferenceItem::query()->ofType('donor-reactions')->count())->toBe(5)
        ->and(ReferenceItem::query()->ofType('deferral-reasons')->count())->toBe(0)
        ->and(ReferenceItem::query()->where('is_system', true)->count())->toBe(11);
});

test('master data index lists items by type', function () {
    ReferenceItem::factory()->create(['type' => 'letter-categories', 'code' => 'UND', 'name' => 'Undangan']);
    ReferenceItem::factory()->create(['type' => 'logistic-categories', 'code' => 'ATK', 'name' => 'Alat tulis']);

    $this->actingAs(User::factory()->withPermissions('master-data.view')->create())
        ->get(route('settings.master-data.index', 'letter-categories'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings-admin/master-data')
            ->where('type', 'letter-categories')
            ->has('records.data', 1)
            ->where('records.data.0.code', 'UND'));

    $this->actingAs(User::factory()->withPermissions('master-data.view')->create())
        ->get(route('settings.master-data.index', 'tidak-ada'))->assertNotFound();
});

test('items can be created with typed attributes and are audited', function () {
    $admin = User::factory()->withPermissions('master-data.create')->create();

    $this->actingAs($admin)->post(route('settings.master-data.store', 'storage-locations'), [
        'code' => 'kul-01',
        'name' => 'Kulkas darah 1',
        'attributes' => ['equipment' => 'blood_bank_refrigerator', 'temp_min' => '2', 'temp_max' => '6', 'capacity' => '200'],
    ])->assertSessionHasNoErrors();

    $item = ReferenceItem::query()->ofType('storage-locations')->firstOrFail();

    expect($item->code)->toBe('KUL-01')
        ->and($item->attributes['temp_min'])->toBe(2)
        ->and($item->attributes['capacity'])->toBe(200)
        ->and(AuditLog::query()->where('event', 'master_data.created')->exists())->toBeTrue();
});

test('attribute ranges and unknown select options are rejected', function () {
    $admin = User::factory()->withPermissions('master-data.create')->create();

    $this->actingAs($admin)->post(route('settings.master-data.store', 'storage-locations'), [
        'code' => 'KUL-02',
        'name' => 'Kulkas 2',
        'attributes' => ['equipment' => 'microwave', 'temp_min' => '8', 'temp_max' => '2'],
    ])->assertSessionHasErrors(['attributes.equipment', 'attributes.temp_min']);
});

test('codes are unique per type but may repeat across types', function () {
    $admin = User::factory()->withPermissions('master-data.create')->create();
    ReferenceItem::factory()->create(['type' => 'letter-categories', 'code' => 'UMUM']);

    $this->actingAs($admin)->post(route('settings.master-data.store', 'letter-categories'), ['code' => 'umum', 'name' => 'Umum'])
        ->assertSessionHasErrors('code');
    $this->actingAs($admin)->post(route('settings.master-data.store', 'logistic-categories'), ['code' => 'UMUM', 'name' => 'Umum'])
        ->assertSessionHasNoErrors();
});

test('system items cannot be deleted or have their code changed', function () {
    $this->seed(MasterDataSeeder::class);
    $admin = User::factory()->withPermissions('master-data.update', 'master-data.delete')->create();
    $item = ReferenceItem::query()->ofType('blood-groups')->where('code', 'A')->firstOrFail();

    $this->actingAs($admin)->delete(route('settings.master-data.destroy', ['blood-groups', $item]))->assertSessionHas('error');
    $this->actingAs($admin)->put(route('settings.master-data.update', ['blood-groups', $item]), ['code' => 'Z', 'name' => 'Golongan Z'])->assertSessionHas('error');

    expect($item->fresh()->code)->toBe('A')->and($item->fresh()->trashed())->toBeFalse();

    $this->actingAs($admin)->put(route('settings.master-data.update', ['blood-groups', $item]), ['code' => 'A', 'name' => 'Golongan A', 'is_active' => true])
        ->assertSessionHasNoErrors();
    expect($item->fresh()->name)->toBe('Golongan A');
});

test('items of another type cannot be modified through a mismatched url', function () {
    $admin = User::factory()->withPermissions('master-data.update', 'master-data.delete')->create();
    $item = ReferenceItem::factory()->create(['type' => 'letter-categories']);

    $this->actingAs($admin)->delete(route('settings.master-data.destroy', ['logistic-categories', $item]))->assertNotFound();
});

test('custom items are soft deleted', function () {
    $admin = User::factory()->withPermissions('master-data.delete')->create();
    $item = ReferenceItem::factory()->create(['type' => 'activity-categories']);

    $this->actingAs($admin)->delete(route('settings.master-data.destroy', ['activity-categories', $item]))->assertSessionHasNoErrors();

    expect($item->fresh()->trashed())->toBeTrue();
});

test('clinical fields carry an SOP hint and no seeded value', function () {
    $fields = app(MasterDataCatalog::class)->type('blood-components')['fields'];

    expect($fields['shelf_life_days']['hint'] ?? '')->toContain('SOP');
});

test('bag types configuration dropdown includes apheresis option', function () {
    $admin = User::factory()->withPermissions('master-data.view', 'master-data.create')->create();

    $this->actingAs($admin)->post(route('settings.master-data.store', 'bag-types'), [
        'code' => 'APH',
        'name' => 'Kantong Apheresis',
        'attributes' => ['configuration' => 'apheresis', 'volume_ml' => '250'],
    ])->assertSessionHasNoErrors();

    $item = ReferenceItem::query()->ofType('bag-types')->where('code', 'APH')->firstOrFail();

    expect($item->attributes['configuration'])->toBe('apheresis');
});

test('storage location equipment and bag configuration options can be added, edited, deactivated when in use, or deleted when unused', function () {
    $admin = User::factory()->withPermissions('master-data.view', 'master-data.create', 'master-data.update', 'master-data.delete')->create();

    // 1. Tambah pilihan baru pada Jenis alat (Lokasi Penyimpanan)
    $this->actingAs($admin)->post(route('settings.master-data.options.store', ['storage-locations', 'equipment']), [
        'label' => 'Ultra Low Freezer',
    ])->assertSessionHasNoErrors();

    // Duplikat label ditolak
    $this->actingAs($admin)->post(route('settings.master-data.options.store', ['storage-locations', 'equipment']), [
        'label' => 'ultra low freezer',
    ])->assertSessionHasErrors('label');

    // Dipakai untuk menambah lokasi penyimpanan baru
    $this->actingAs($admin)->post(route('settings.master-data.store', 'storage-locations'), [
        'code' => 'ULF-01',
        'name' => 'Freezer Ultra Low 1',
        'attributes' => ['equipment' => 'ultra_low_freezer', 'temp_min' => '-80', 'temp_max' => '-60'],
    ])->assertSessionHasNoErrors();

    // Ubah nama pilihan
    $this->actingAs($admin)->put(route('settings.master-data.options.update', ['storage-locations', 'equipment', 'ultra_low_freezer']), [
        'label' => 'Freezer -80C',
    ])->assertSessionHasNoErrors();

    $catalog = app(MasterDataCatalog::class);
    expect($catalog->type('storage-locations')['fields']['equipment']['options']['ultra_low_freezer'])->toBe('Freezer -80C');

    // Hapus pilihan yang sudah terpakai -> dinonaktifkan (hilang dari dropdown options, tetapi label tetap tersimpan di option_labels)
    $this->actingAs($admin)->delete(route('settings.master-data.options.destroy', ['storage-locations', 'equipment', 'ultra_low_freezer']))
        ->assertSessionHasNoErrors();

    $afterDeactivate = $catalog->type('storage-locations')['fields']['equipment'];
    expect($afterDeactivate['options'])->not->toHaveKey('ultra_low_freezer')
        ->and($afterDeactivate['option_labels']['ultra_low_freezer'])->toBe('Freezer -80C');

    // Pilihan baru yang belum pernah dipakai dihapus permanen
    $this->actingAs($admin)->post(route('settings.master-data.options.store', ['storage-locations', 'equipment']), [
        'label' => 'Coolbox Sementara',
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->delete(route('settings.master-data.options.destroy', ['storage-locations', 'equipment', 'coolbox_sementara']))
        ->assertSessionHasNoErrors();

    $afterDelete = $catalog->type('storage-locations')['fields']['equipment'];
    expect($afterDelete['options'])->not->toHaveKey('coolbox_sementara')
        ->and($afterDelete['option_labels'])->not->toHaveKey('coolbox_sementara');

    // 2. Konfigurasi Jenis Kantong mendukung tambah, ubah, dan nonaktif saat sudah dipakai
    $this->actingAs($admin)->post(route('settings.master-data.options.store', ['bag-types', 'configuration']), [
        'label' => 'Filter Leuko',
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('settings.master-data.store', 'bag-types'), [
        'code' => 'FLT-450',
        'name' => 'Kantong Filter Leukosit 450 ml',
        'attributes' => ['configuration' => 'filter_leuko', 'volume_ml' => '450'],
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->delete(route('settings.master-data.options.destroy', ['bag-types', 'configuration', 'filter_leuko']))
        ->assertSessionHasNoErrors();

    $bagField = $catalog->type('bag-types')['fields']['configuration'];
    expect($bagField['options'])->not->toHaveKey('filter_leuko')
        ->and($bagField['option_labels']['filter_leuko'])->toBe('Filter Leuko')
        ->and(AuditLog::query()->where('event', 'master_data.option_created')->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'master_data.option_updated')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'master_data.option_deactivated')->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'master_data.option_deleted')->count())->toBe(1);
});
