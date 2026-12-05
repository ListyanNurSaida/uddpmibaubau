<?php

use App\Models\Signatory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('signatories can be created with private signature files', function () {
    Storage::fake('local');
    $admin = User::factory()->withPermissions('signatories.view', 'signatories.create')->create();

    $this->actingAs($admin)->post(route('settings.signatories.store'), [
        'name' => 'dr. Kepala UDD',
        'position_title' => 'Kepala UDD',
        'document_types' => ['letter', 'report'],
        'signature' => UploadedFile::fake()->image('ttd.png', 300, 100),
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $signatory = Signatory::query()->firstOrFail();
    Storage::disk('local')->assertExists($signatory->signature_path);

    $this->actingAs($admin)->get(route('settings.signatories.file', [$signatory, 'signature']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($admin)->get(route('settings.signatories.file', [$signatory, 'stamp']))->assertNotFound();
});

test('signature files are not accessible without permission or as guest', function () {
    Storage::fake('local');
    $signatory = Signatory::factory()->create(['signature_path' => UploadedFile::fake()->image('ttd.png')->store('signatories', 'local')]);

    $this->actingAs(User::factory()->create())->get(route('settings.signatories.file', [$signatory, 'signature']))->assertForbidden();
    auth()->logout();
    $this->get(route('settings.signatories.file', [$signatory, 'signature']))->assertRedirect(route('login'));
});

test('signature upload must be png and document types valid', function () {
    Storage::fake('local');
    $admin = User::factory()->withPermissions('signatories.create')->create();

    $this->actingAs($admin)->post(route('settings.signatories.store'), [
        'name' => 'X',
        'position_title' => 'Y',
        'document_types' => ['nuclear-codes'],
        'signature' => UploadedFile::fake()->create('ttd.svg', 2, 'image/svg+xml'),
        'valid_from' => '2026-12-01',
        'valid_until' => '2026-11-01',
    ])->assertSessionHasErrors(['document_types.0', 'signature', 'valid_until']);
});

test('replacing a signature removes the old file after commit', function () {
    Storage::fake('local');
    $admin = User::factory()->withPermissions('signatories.update')->create();
    $old = UploadedFile::fake()->image('lama.png')->store('signatories', 'local');
    $signatory = Signatory::factory()->create(['signature_path' => $old]);

    $this->actingAs($admin)->post(route('settings.signatories.update', $signatory), [
        '_method' => 'put',
        'name' => $signatory->name,
        'position_title' => $signatory->position_title,
        'document_types' => ['letter'],
        'signature' => UploadedFile::fake()->image('baru.png'),
    ])->assertSessionHasNoErrors();

    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists($signatory->fresh()->signature_path);
});
