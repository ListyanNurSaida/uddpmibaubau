<?php

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\ApiCredentialManager;
use App\Services\Settings\ApplyRuntimeSettings;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
});

test('centralized settings hub and platform pages enforce special access', function () {
    $plainUser = User::factory()->create();
    $limitedAdmin = User::factory()->withPermissions('stock-settings.view')->create();
    $systemAdmin = User::factory()->withPermissions(
        'system-settings.view',
        'system-settings.update',
        'backup-settings.view',
        'backup-settings.update',
        'api-integrations.view',
        'api-integrations.update',
    )->create();

    $this->actingAs($plainUser)->get(route('settings.center'))->assertForbidden();
    $this->actingAs($plainUser)->get(route('settings.platform.index'))->assertForbidden();

    // Pengguna dengan izin pengaturan tertentu hanya melihat kartu domain miliknya di hub
    $this->actingAs($limitedAdmin)
        ->get(route('settings.center'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings-admin/hub')
            ->has('sections', 1)
            ->where('sections.0.key', 'stock_lab'));

    $this->actingAs($limitedAdmin)->get(route('settings.platform.index'))->assertForbidden();

    $this->actingAs($systemAdmin)
        ->get(route('settings.center'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings-admin/hub'));

    $superAdmin = User::factory()->superAdmin()->create();
    $this->actingAs($superAdmin)
        ->get(route('settings.center'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings-admin/hub')->has('sections', 15));

    $this->actingAs($systemAdmin)
        ->get(route('settings.platform.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings-admin/platform')
            ->where('can.updateSystem', true)
            ->where('can.updateIntegrations', true)
            ->has('integrations', 4));
});

test('publication, export, backup, and audit settings persist at runtime and are audited', function () {
    $admin = User::factory()->withPermissions('system-settings.view', 'system-settings.update', 'backup-settings.view', 'backup-settings.update')->create();

    $this->actingAs($admin)->put(route('settings.platform.publications'), [
        'default_preset' => 'instagram_portrait',
        'min_px' => 480,
        'max_px' => 3000,
        'jpg_quality' => 88,
        'png_compression' => 5,
    ])->assertRedirect();

    $this->actingAs($admin)->put(route('settings.platform.exports'), [
        'queue_threshold' => 1000,
        'export_retention_days' => 14,
        'max_range_days' => 180,
        'default_format' => 'pdf',
        'csv_delimiter' => ',',
        'pdf_orientation' => 'landscape',
    ])->assertRedirect();

    $this->actingAs($admin)->put(route('settings.platform.backup'), [
        'auto_enabled' => true,
        'schedule_frequency' => 'weekly',
        'schedule_time' => '03:30',
        'daily_retention_days' => 10,
        'weekly_retention_weeks' => 8,
        'monthly_retention_months' => 12,
        'compress' => true,
        'include_media' => false,
        'offsite_enabled' => true,
        'offsite_label' => 'Server Cadangan Offline',
    ])->assertRedirect();

    $this->actingAs($admin)->put(route('settings.platform.audit'), [
        'retention_days' => 730,
        'log_exports' => true,
        'log_sensitive_views' => true,
    ])->assertRedirect();

    app(ApplyRuntimeSettings::class)->apply();

    expect(config('publications.dimensions.min_px'))->toBe(480)
        ->and(config('publications.default_preset'))->toBe('instagram_portrait')
        ->and(config('reporting.queue_threshold'))->toBe(1000)
        ->and(config('reporting.default_format'))->toBe('pdf')
        ->and(config('udd.backup.weekly_retention_weeks'))->toBe(8)
        ->and(config('udd.backup.offsite_label'))->toBe('Server Cadangan Offline')
        ->and(config('udd.audit.retention_days'))->toBe(730)
        ->and(AuditLog::query()->where('event', 'settings.publication_settings_updated')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'settings.export_settings_updated')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'settings.backup_policy_updated')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'settings.audit_policy_updated')->exists())->toBeTrue();
});

test('api integration secrets are encrypted at rest, masked in UI props, and never logged in plaintext', function () {
    $admin = User::factory()->withPermissions('api-integrations.view', 'api-integrations.update')->create();
    $secret = 'sk-live-secret-token-987654321';
    $webhookSecret = 'whsec-private-abc999';

    $this->actingAs($admin)
        ->put(route('settings.platform.integrations', 'simrs_bridge'), [
            'enabled' => true,
            'endpoint_url' => 'https://simrs.rsudbaubau.go.id/api/blood',
            'auth_type' => 'bearer',
            'api_key' => $secret,
            'webhook_secret' => $webhookSecret,
        ])
        ->assertRedirect();

    $row = Setting::query()->where('key', 'api_integrations.simrs_bridge')->firstOrFail();
    $stored = (array) $row->value;

    expect($stored['api_key_encrypted'])->not->toContain($secret)
        ->and(Crypt::decryptString($stored['api_key_encrypted']))->toBe($secret)
        ->and(app(ApiCredentialManager::class)->decryptSecret('simrs_bridge'))->toBe($secret);

    $this->actingAs($admin)
        ->get(route('settings.platform.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('integrations.0.enabled', true)
            ->where('integrations.0.has_api_key', true)
            ->where('integrations.0.api_key_masked', '••••••••4321')
            ->where('integrations.0.webhook_secret_masked', '••••••••c999'));

    $audit = AuditLog::query()->where('event', 'settings.api_credential_updated')->firstOrFail();
    expect(json_encode($audit->toArray()))->not->toContain($secret)
        ->and(json_encode($audit->toArray()))->not->toContain($webhookSecret);
});

test('website SEO and landing page banner settings apply to public website and are audited', function () {
    $admin = User::factory()->withPermissions('website-content.view', 'website-content.update')->create();

    $this->actingAs($admin)->put(route('settings.website.update'), [
        'vision' => 'Pelayanan darah aman dan cepat.',
        'about' => 'Profil UDD resmi.',
        'mission' => "Menjaga ketersediaan stok\nMelayani secara profesional",
        'services' => 'Donor Sukarela | Pelayanan setiap hari',
        'requirements' => 'Sehat jasmani',
        'preparation' => 'Istirahat cukup',
        'seo_meta_title' => 'UDD PMI Baubau — Donor Darah Terkini',
        'seo_meta_description' => 'Cek stok darah resmi dan jadwal mobil unit di Kota Baubau.',
        'seo_meta_keywords' => 'donor darah baubau, pmi baubau',
        'banner_enabled' => true,
        'banner_text' => 'Jadwal mobil unit akhir pekan tersedia di Pantai Kamali.',
        'banner_url' => '/jadwal-donor',
    ])->assertRedirect();

    app(ApplyRuntimeSettings::class)->apply();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Cek stok darah resmi dan jadwal mobil unit di Kota Baubau.')
        ->assertSee('Jadwal mobil unit akhir pekan tersedia di Pantai Kamali.');

    expect(AuditLog::query()->where('event', 'settings.website_content_updated')->exists())->toBeTrue();
});
