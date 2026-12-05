<?php

use App\Models\AuditLog;
use App\Models\BackupRecord;
use App\Models\RestoreLog;
use App\Models\User;
use App\Services\Backup\BackupService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    Storage::fake('local');
    Storage::fake('backups_offsite');
});

test('backup page is restricted to administrators with backups permission', function () {
    $staff = User::factory()->withPermissions('system-settings.view', 'blood-stock.view')->create();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($staff)->get(route('backups.index'))->assertForbidden();
    $this->actingAs($staff)->post(route('backups.database.store'), ['format' => 'sql.gz', 'retention_tier' => 'daily'])->assertForbidden();

    $this->actingAs($admin)
        ->get(route('backups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('backups/index')
            ->where('can.create', true)
            ->where('can.download', true)
            ->where('can.restore', true));
});

test('manual database backup exports sql and sql.gz with schema, data, indexes, checksum, and encrypted offsite copy', function () {
    $admin = User::factory()->superAdmin()->create(['name' => 'Admin Sistem']);

    $this->actingAs($admin)->post(route('backups.database.store'), [
        'format' => 'sql',
        'retention_tier' => 'daily',
        'includes_schema' => true,
        'includes_data' => true,
        'includes_indexes' => true,
        'includes_foreign_keys' => true,
        'includes_triggers' => true,
        'includes_routines' => true,
        'encrypt' => false,
    ])->assertRedirect();

    $sqlBackup = BackupRecord::query()->where('format', 'sql')->firstOrFail();

    expect($sqlBackup->filename)->toStartWith('udd-pmi-baubau-db-')->toEndWith('-daily.sql')
        ->and($sqlBackup->checksum_sha256)->toHaveLength(64)
        ->and($sqlBackup->status)->toBe('completed')
        ->and($sqlBackup->offsite_disk)->toBe('backups_offsite')
        ->and(Storage::disk('local')->exists($sqlBackup->path))->toBeTrue()
        ->and(Storage::disk('backups_offsite')->exists($sqlBackup->offsite_path))->toBeTrue();

    $rawSql = Storage::disk('local')->get($sqlBackup->path);
    expect($rawSql)->toContain('CREATE TABLE')->toContain('INSERT INTO')
        ->and(hash('sha256', $rawSql))->toBe($sqlBackup->checksum_sha256);

    // Salinan off-site terenkripsi tidak memuat SQL plaintext secara langsung dan dapat didekripsi kembali
    $offsiteCipher = Storage::disk('backups_offsite')->get($sqlBackup->offsite_path);
    expect($offsiteCipher)->not->toContain('CREATE TABLE')
        ->and(hash('sha256', base64_decode(Crypt::decryptString($offsiteCipher), true)))->toBe($sqlBackup->checksum_sha256);

    // Cek juga format terkompresi sql.gz + download teraudit
    $this->actingAs($admin)->post(route('backups.database.store'), [
        'format' => 'sql.gz',
        'retention_tier' => 'weekly',
        'encrypt' => true,
    ])->assertRedirect();

    $gzBackup = BackupRecord::query()->where('format', 'sql.gz')->firstOrFail();
    expect($gzBackup->is_encrypted)->toBeTrue()
        ->and($gzBackup->filename)->toEndWith('-weekly.sql.gz.enc');

    $downloadResponse = $this->actingAs($admin)->get(route('backups.download', $gzBackup));
    $downloadResponse->assertOk();
    expect(hash('sha256', $downloadResponse->streamedContent()))->toBe($gzBackup->checksum_sha256)
        ->and(AuditLog::query()->where('event', 'backups.downloaded')->exists())->toBeTrue();
});

test('media backup bundles uploads separately and scheduled retention prunes expired backups', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->post(route('backups.media.store'), [
        'retention_tier' => 'monthly',
        'encrypt' => false,
    ])->assertRedirect();

    $media = BackupRecord::query()->where('kind', 'media')->firstOrFail();
    expect($media->filename)->toStartWith('udd-pmi-baubau-media-')->toEndWith('-monthly.zip')
        ->and($media->status)->toBe('completed')
        ->and(Storage::disk('local')->exists($media->path))->toBeTrue();

    // Uji command terjadwal otomatis + retensi
    $this->artisan('backup:run --tier=daily --media --force')->assertSuccessful();
    expect(BackupRecord::query()->where('trigger_type', 'scheduled')->count())->toBeGreaterThanOrEqual(2);

    // Simulasikan backup harian kedaluwarsa dan uji pembersihan retensi
    $oldBackup = BackupRecord::query()->where('retention_tier', 'daily')->firstOrFail();
    $oldBackup->forceFill(['expires_at' => now()->subDay()])->save();

    $pruned = app(BackupService::class)->pruneExpired();
    expect($pruned)->toBeGreaterThanOrEqual(1)
        ->and($oldBackup->fresh()->status)->toBe('pruned')
        ->and(Storage::disk('local')->exists($oldBackup->path))->toBeFalse()
        ->and(AuditLog::query()->where('event', 'backups.pruned')->exists())->toBeTrue();
});

test('isolated restore test logs restored tables and timing while production restore enforces multi-layer guards', function () {
    $admin = User::factory()->superAdmin()->create(['password' => Hash::make('AdminRahasia123!')]);

    $this->actingAs($admin)->post(route('backups.database.store'), [
        'format' => 'sql.gz',
        'retention_tier' => 'manual',
    ])->assertRedirect();

    $backup = BackupRecord::query()->firstOrFail();

    // Uji restore produksi ditolak sebelum uji restore terisolasi lulus
    $this->actingAs($admin)->post(route('backups.restore-production', $backup), [
        'current_password' => 'AdminRahasia123!',
        'confirmation_phrase' => 'RESTORE PRODUKSI '.$backup->filename,
        'approval_reference' => 'SK-UDD-001/2026',
        'acknowledge_downtime' => true,
    ])->assertSessionHasErrors('restore');

    // Jalankan uji restore ke lingkungan terisolasi
    $this->actingAs($admin)->post(route('backups.restore-test', $backup))->assertRedirect();

    $testLog = RestoreLog::query()->where('backup_id', $backup->id)->where('environment', 'isolated_test')->firstOrFail();
    expect($testLog->status)->toBe('completed')
        ->and($testLog->checksum_verified)->toBeTrue()
        ->and($testLog->tables_restored)->toBeGreaterThan(0)
        ->and($testLog->duration_ms)->toBeGreaterThanOrEqual(1)
        ->and(AuditLog::query()->where('event', 'backups.restore_tested')->exists())->toBeTrue();

    // Setelah uji terisolasi lulus pun, restore produksi via web tetap diblokir jika BACKUP_ALLOW_WEB_PRODUCTION_RESTORE=false
    $this->actingAs($admin)->post(route('backups.restore-production', $backup), [
        'current_password' => 'AdminRahasia123!',
        'confirmation_phrase' => 'SALAH',
        'approval_reference' => 'SK-UDD-001/2026',
        'acknowledge_downtime' => true,
    ])->assertSessionHasErrors('confirmation_phrase');

    $this->actingAs($admin)->post(route('backups.restore-production', $backup), [
        'current_password' => 'AdminRahasia123!',
        'confirmation_phrase' => 'RESTORE PRODUKSI '.$backup->filename,
        'approval_reference' => 'SK-UDD-001/2026',
        'acknowledge_downtime' => true,
    ])->assertSessionHasErrors('restore');

    expect(AuditLog::query()->where('event', 'backups.production_restore_blocked')->exists())->toBeTrue();
});
