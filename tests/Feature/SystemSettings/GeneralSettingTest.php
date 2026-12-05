<?php

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\ApplyRuntimeSettings;
use App\Support\Format;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function reapplySettings(): void
{
    Cache::forget('settings.all');
    app(ApplyRuntimeSettings::class)->apply();
}

test('general settings page requires a settings permission', function () {
    $this->actingAs(User::factory()->create())->get(route('settings.general.index'))->assertForbidden();

    $this->actingAs(User::factory()->withPermissions('udd-profile.view')->create())
        ->get(route('settings.general.index'))
        ->assertInertia(fn (Assert $page) => $page->component('settings-admin/general')->where('can.updateProfile', false));
});

test('profile update is stored, audited and reflected on the landing page', function () {
    $admin = User::factory()->withPermissions('udd-profile.update')->create();

    $this->actingAs($admin)->put(route('settings.general.profile'), [
        'name' => 'UDD PMI Kota Baubau Uji',
        'short_name' => 'UDD Baubau',
        'city' => 'Kota Baubau',
        'province' => 'Sulawesi Tenggara',
        'phone' => '(0402) 123-456',
        'footer_description' => 'Deskripsi footer khusus pengujian.',
        'social' => ['instagram' => 'https://instagram.com/uddbaubau'],
    ])->assertSessionHasNoErrors();

    expect(Setting::query()->where('key', 'udd.name')->value('value'))->toBe('UDD PMI Kota Baubau Uji')
        ->and(AuditLog::query()->where('event', 'settings.udd_profile_updated')->exists())->toBeTrue();

    reapplySettings();
    auth()->logout();

    $this->get(route('home'))->assertOk()->assertSee('UDD PMI Kota Baubau Uji')->assertSee('Deskripsi footer khusus pengujian.');
});

test('profile update validates phone and social links', function () {
    $admin = User::factory()->withPermissions('udd-profile.update')->create();

    $this->actingAs($admin)->put(route('settings.general.profile'), [
        'name' => 'UDD', 'short_name' => 'UDD', 'city' => 'Baubau', 'province' => 'Sultra',
        'phone' => 'telepon<script>',
        'social' => ['instagram' => 'javascript:alert(1)'],
    ])->assertSessionHasErrors(['phone', 'social.instagram']);
});

test('only unchanged keys are skipped when saving settings', function () {
    $admin = User::factory()->withPermissions('udd-profile.update')->create();
    $payload = ['name' => 'UDD A', 'short_name' => 'A', 'city' => 'Baubau', 'province' => 'Sultra'];

    $this->actingAs($admin)->put(route('settings.general.profile'), $payload);
    $count = AuditLog::query()->where('event', 'settings.udd_profile_updated')->count();
    $this->actingAs($admin)->put(route('settings.general.profile'), $payload);

    expect(AuditLog::query()->where('event', 'settings.udd_profile_updated')->count())->toBe($count);
});

test('identity assets accept images and reject svg', function () {
    Storage::fake('public');
    $admin = User::factory()->withPermissions('udd-profile.update')->create();

    $this->actingAs($admin)->post(route('settings.general.assets.upload', 'logo'), [
        'file' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post(route('settings.general.assets.upload', 'logo'), [
        'file' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertSessionHasNoErrors();

    $path = Setting::query()->where('key', 'udd.logo_path')->value('value');
    expect($path)->toStartWith('storage/identity/logo-');
    Storage::disk('public')->assertExists(str($path)->after('storage/')->toString());

    $this->actingAs($admin)->post(route('settings.general.assets.upload', 'unknown'), [
        'file' => UploadedFile::fake()->image('x.png'),
    ])->assertNotFound();
});

test('removing an asset deletes the stored file', function () {
    Storage::fake('public');
    $admin = User::factory()->withPermissions('udd-profile.update')->create();
    $this->actingAs($admin)->post(route('settings.general.assets.upload', 'favicon'), ['file' => UploadedFile::fake()->image('favicon.png', 32, 32)]);
    $path = Setting::query()->where('key', 'udd.favicon_path')->value('value');
    reapplySettings();

    $this->actingAs($admin)->delete(route('settings.general.assets.delete', 'favicon'))->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing(str($path)->after('storage/')->toString());
    expect(Setting::query()->where('key', 'udd.favicon_path')->value('value'))->toBeNull();
});

test('system settings change timezone, date format and table defaults', function () {
    $admin = User::factory()->withPermissions('system-settings.update')->create();

    $this->actingAs($admin)->put(route('settings.general.system'), [
        'timezone' => 'Asia/Jakarta',
        'date_format' => 'd/m/Y',
        'locale' => 'id',
        'report_show_logo' => true,
        'per_page_options' => [25, 50, 10],
        'default_per_page' => 25,
        'allow_all' => false,
        'max_rows' => 300,
    ])->assertSessionHasNoErrors();

    reapplySettings();

    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(config('udd.date_format'))->toBe('d/m/Y')
        ->and(config('udd.table.per_page_options'))->toBe([10, 25, 50])
        ->and(config('udd.table.allow_all'))->toBeFalse()
        ->and(Format::date(Carbon::parse('2026-11-28 10:00')))->toBe('28/11/2026');
});

test('system settings reject unsupported values', function () {
    $admin = User::factory()->withPermissions('system-settings.update')->create();

    $this->actingAs($admin)->put(route('settings.general.system'), [
        'timezone' => 'Europe/London',
        'date_format' => 'Y',
        'locale' => 'fr',
        'per_page_options' => [10, 7],
        'default_per_page' => 50,
        'max_rows' => 99999,
    ])->assertSessionHasErrors(['timezone', 'date_format', 'locale', 'per_page_options.1', 'default_per_page', 'max_rows']);
});

test('updating profile needs update permission even with view', function () {
    $viewer = User::factory()->withPermissions('udd-profile.view', 'system-settings.view')->create();

    $this->actingAs($viewer)->put(route('settings.general.profile'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($viewer)->put(route('settings.general.system'), [])->assertForbidden();
});
