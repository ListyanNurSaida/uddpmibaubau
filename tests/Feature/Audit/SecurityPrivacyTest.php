<?php

use App\Http\Controllers\System\SignedFileController;
use App\Models\AuditLog;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Security\UploadedFileScanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
});

test('audit log viewer enforces permissions, filters events, and masks medical/patient fields', function () {
    $plainUser = User::factory()->create();
    $auditor = User::factory()->withPermissions('audit.view', 'audit.export')->create(['name' => 'Auditor UDD']);

    app(AuditLogger::class)->log(
        'blood_requests.updated',
        oldValues: ['patient_reference' => 'RM-1111', 'indication' => 'Diagnosis lama', 'status' => 'submitted'],
        newValues: ['patient_reference' => 'RM-2222', 'indication' => 'Anemia berat', 'requester_phone' => '081299998888', 'status' => 'verified'],
    );

    $this->actingAs($plainUser)->get(route('audit.index'))->assertForbidden();

    $this->actingAs($auditor)
        ->get(route('audit.index', ['event' => 'blood_requests.']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('audit/index')
            ->has('records.data', 1)
            ->where('records.data.0.event', 'blood_requests.updated')
            ->where('records.data.0.old_values.patient_reference', '***')
            ->where('records.data.0.old_values.indication', '***')
            ->where('records.data.0.new_values.patient_reference', '***')
            ->where('records.data.0.new_values.requester_phone', '***')
            ->where('records.data.0.new_values.status', 'verified')
            ->where('can.export', true));
});

test('web responses attach security headers and reject spoofed executable uploads', function () {
    $response = $this->get(route('home'));
    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    $scanner = app(UploadedFileScanner::class);

    $safeFile = UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n");
    $scanner->assertSafe($safeFile, ['pdf', 'jpg', 'png'], 1024);

    $spoofedPhp = UploadedFile::fake()->createWithContent('malware.jpg', '<?php echo "disguised-script-test"; ?>');
    try {
        $scanner->assertSafe($spoofedPhp, ['jpg', 'png'], 1024);
        $this->fail('Expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('file');
    }

    expect(AuditLog::query()->where('event', 'security.malicious_upload_blocked')->exists())->toBeTrue();
});

test('signed download enforces cryptographic signature, authorization, path safety, and audit logging', function () {
    Storage::fake('local');
    Storage::disk('local')->put('private-docs/hasil-rahasia.pdf', 'DOKUMEN RAHASIA');

    $viewer = User::factory()->withPermissions('distributions.view')->create();
    $unprivileged = User::factory()->create();

    $signedUrl = SignedFileController::temporaryUrl('private-docs/hasil-rahasia.pdf', 'distributions.view', 'hasil-rahasia.pdf');

    // URL tanpa signature valid ditolak (403)
    $this->actingAs($viewer)
        ->get(route('security.signed-download', ['path' => base64_encode('private-docs/hasil-rahasia.pdf'), 'permission' => 'distributions.view']))
        ->assertForbidden();

    // Pengguna tanpa permission yang cocok tetap ditolak meski membawa signature valid (403)
    $this->actingAs($unprivileged)->get($signedUrl)->assertForbidden();

    // Pengguna berizin dengan signature valid berhasil mengunduh dan tercatat di audit
    $download = $this->actingAs($viewer)->get($signedUrl);
    $download->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($download->streamedContent())->toBe('DOKUMEN RAHASIA')
        ->and(AuditLog::query()->where('event', 'files.signed_downloaded')->exists())->toBeTrue();
});

test('retention purge deletes expired report exports and aged audit logs according to policy', function () {
    Storage::fake('local');
    Storage::disk('local')->put('exports/old-report.csv', 'a;b');

    $user = User::factory()->create();
    $expiredExport = ReportExport::query()->create([
        'user_id' => $user->id,
        'module' => 'distributions',
        'title' => 'Laporan Lama',
        'format' => 'csv',
        'status' => 'completed',
        'file_path' => 'exports/old-report.csv',
        'filename' => 'old-report.csv',
        'row_count' => 1,
        'expires_at' => now()->subDay(),
    ]);

    DB::table('audit_logs')->insert([
        'user_id' => $user->id,
        'event' => 'auth.login',
        'created_at' => now()->subDays(400),
    ]);
    DB::table('audit_logs')->insert([
        'user_id' => $user->id,
        'event' => 'auth.login',
        'created_at' => now()->subDays(2),
    ]);

    $this->artisan('retention:purge')->assertSuccessful();

    expect(ReportExport::query()->find($expiredExport->id))->toBeNull()
        ->and(Storage::disk('local')->exists('exports/old-report.csv'))->toBeFalse()
        ->and(DB::table('audit_logs')->where('created_at', '<', now()->subDays(365))->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'retention.purged')->exists())->toBeTrue();
});

test('public privacy policy and consent page renders cleanly and appears in sitemap', function () {
    $this->get(route('public.privacy'))
        ->assertOk()
        ->assertSee('Kebijakan Privasi')
        ->assertSee('Pemisahan Data Publik, Internal, dan Medis')
        ->assertSee('Kebijakan Retensi');

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee(route('public.privacy'), false);
});
