<?php

use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Publication;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Support\Barcode\QrMatrix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('publication studio routes enforce authorization', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('publications.index'))->assertForbidden();
    $this->actingAs($user)->get(route('publications.create'))->assertForbidden();
    $this->actingAs($user)->post(route('publications.store'), [])->assertForbidden();
    $this->actingAs($user)->get(route('publications.qr-preview'))->assertForbidden();
});

test('presets and custom dimensions validate pixel bounds and aspect ratios', function () {
    $user = grantPermissions(User::factory()->create(), 'publications.view', 'publications.create');
    $design = config('publications.official_templates.pmi_stock_update.design_data');

    // Preset Instagram Portrait 4:5 -> 1080x1350
    $this->actingAs($user)->post(route('publications.store'), [
        'title' => 'Stok IG Portrait',
        'category' => 'blood_stock',
        'preset_key' => 'instagram_portrait',
        'design_data' => $design,
    ])->assertRedirect();

    $pub = Publication::query()->latest('id')->firstOrFail();
    expect($pub->width_px)->toBe(1080)
        ->and($pub->height_px)->toBe(1350)
        ->and($pub->aspect_ratio)->toBe('4:5');

    // Ukuran kustom di bawah minimum atau rasio ekstrem ditolak
    $this->actingAs($user)->post(route('publications.store'), [
        'title' => 'Terlalu Kecil',
        'category' => 'announcement',
        'preset_key' => 'custom',
        'width_px' => 200,
        'height_px' => 400,
        'design_data' => $design,
    ])->assertSessionHasErrors('width_px');

    $this->actingAs($user)->post(route('publications.store'), [
        'title' => 'Rasio Ekstrem',
        'category' => 'announcement',
        'preset_key' => 'custom',
        'width_px' => 3000,
        'height_px' => 400,
        'design_data' => $design,
    ])->assertSessionHasErrors('width_px');

    // Ukuran kustom valid
    $this->actingAs($user)->post(route('publications.store'), [
        'title' => 'Banner Kustom',
        'category' => 'announcement',
        'preset_key' => 'custom',
        'width_px' => 1600,
        'height_px' => 900,
        'design_data' => $design,
    ])->assertRedirect();

    $custom = Publication::query()->latest('id')->firstOrFail();
    expect($custom->width_px)->toBe(1600)
        ->and($custom->height_px)->toBe(900)
        ->and($custom->aspect_ratio)->toBe('16:9');
});

test('qr matrix generates valid finder patterns and svg output', function () {
    $matrix = QrMatrix::matrix('https://udd.pmibaubau.example/stok-darah');
    $n = count($matrix);

    expect($n)->toBeGreaterThanOrEqual(21)
        // Finder pattern pojok kiri atas & kanan atas
        ->and($matrix[0][0])->toBe(1)
        ->and($matrix[0][6])->toBe(1)
        ->and($matrix[1][1])->toBe(0)
        ->and($matrix[3][3])->toBe(1)
        ->and($matrix[0][$n - 1])->toBe(1);

    $svg = QrMatrix::svg('https://udd.pmibaubau.example/stok-darah');
    expect($svg)->toContain('<svg')->toContain('<rect');
});

test('publication pulls validated public blood stock, supports versioning, duplication, and requires approval before export', function () {
    Storage::fake('local');

    // Siapkan 1 kantong stok publik tervalidasi
    $compType = ReferenceItem::query()->create([
        'type' => 'blood-components', 'code' => 'PRC', 'name' => 'Packed Red Cells',
        'attributes' => ['show_public' => 'yes'],
    ]);
    $bagType = ReferenceItem::query()->create(['type' => 'bag-types', 'code' => 'SGL', 'name' => 'Single']);
    $donor = Donor::factory()->create(['blood_group' => 'O', 'rhesus' => 'POS']);
    $screening = DonorScreening::factory()->create(['donor_id' => $donor->id, 'category' => 'voluntary', 'decision' => 'eligible']);
    $donation = Donation::factory()->create([
        'donor_id' => $donor->id, 'screening_id' => $screening->id, 'bag_type_id' => $bagType->id,
        'category' => 'voluntary', 'status' => 'completed',
    ]);
    $unit = BloodUnit::query()->create([
        'donation_id' => $donation->id, 'bag_number' => $donation->bag_number,
        'abo' => 'O', 'rh' => 'POS', 'collected_at' => now(), 'status' => 'processed',
    ]);
    $comp = new BloodComponent;
    $comp->forceFill([
        'blood_unit_id' => $unit->id, 'component_number' => $donation->bag_number.'-PRC',
        'component_type_id' => $compType->id, 'abo' => 'O', 'rh' => 'POS',
        'status' => 'released', 'produced_at' => now()->subHour(), 'expires_at' => now()->addDays(20),
    ])->save();

    $designer = grantPermissions(User::factory()->create(), 'publications.view', 'publications.create', 'publications.update', 'publications.export');
    $approver = grantPermissions(User::factory()->create(), 'publications.view', 'publications.approve', 'publications.reject', 'publications.export');

    $design = config('publications.official_templates.pmi_stock_update.design_data');

    $this->actingAs($designer)->post(route('publications.store'), [
        'title' => 'Update Stok Mingguan',
        'category' => 'blood_stock',
        'preset_key' => 'facebook_post',
        'design_data' => $design,
    ])->assertRedirect();

    $pub = Publication::query()->firstOrFail();

    // Memuat stok O = 1 dari sumber tervalidasi
    $oGroup = collect($pub->stock_snapshot['groups'] ?? [])->firstWhere('blood_group', 'O');
    expect($oGroup['total_bags'])->toBe(1);

    // Upload aset gambar ke desain
    $this->actingAs($designer)->post(route('publications.assets.store', $pub), [
        'file' => UploadedFile::fake()->image('kegiatan.jpg', 600, 400),
    ])->assertRedirect();
    $asset = $pub->assets()->firstOrFail();

    $design['elements'][] = [
        'id' => 'img-1', 'type' => 'image', 'x_pct' => 60, 'y_pct' => 20, 'w_pct' => 30, 'h_pct' => 30, 'asset_id' => $asset->id,
    ];

    // Simpan versi baru (v2)
    $this->actingAs($designer)->put(route('publications.update', $pub), [
        'title' => 'Update Stok Mingguan v2',
        'category' => 'blood_stock',
        'preset_key' => 'facebook_post',
        'save_new_version' => true,
        'change_note' => 'Tambah foto dokumentasi',
        'design_data' => $design,
    ])->assertRedirect();

    expect($pub->fresh()->version)->toBe(2)
        ->and($pub->versions()->count())->toBe(2);

    // Ekspor sebelum disetujui ditolak (422)
    $this->actingAs($designer)->get(route('publications.export', ['publication' => $pub->id, 'format' => 'png']))
        ->assertStatus(422);

    // Duplikasi & simpan sebagai template
    $this->actingAs($designer)->post(route('publications.duplicate', $pub), ['as_template' => true])->assertRedirect();
    expect(Publication::query()->where('is_template', true)->count())->toBe(1);

    // Ajukan & setujui
    $this->actingAs($designer)->post(route('publications.submit', $pub))->assertRedirect();
    $this->actingAs($approver)->post(route('publications.approve', $pub), ['note' => 'Sesuai SOP visual'])->assertRedirect();
    expect($pub->fresh()->status)->toBe('approved');

    // Uji ekspor PNG, JPG, PDF beserta resolusi tepat (1200x630)
    $pngResp = $this->actingAs($designer)->get(route('publications.export', ['publication' => $pub->id, 'format' => 'png']));
    $pngResp->assertOk()->assertHeader('Content-Type', 'image/png');
    $pngInfo = getimagesizefromstring($pngResp->getContent());
    expect($pngInfo[0])->toBe(1200)->and($pngInfo[1])->toBe(630)->and($pngInfo['mime'])->toBe('image/png');

    $jpgResp = $this->actingAs($designer)->get(route('publications.export', ['publication' => $pub->id, 'format' => 'jpg']));
    $jpgResp->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $jpgInfo = getimagesizefromstring($jpgResp->getContent());
    expect($jpgInfo[0])->toBe(1200)->and($jpgInfo[1])->toBe(630)->and($jpgInfo['mime'])->toBe('image/jpeg');

    $pdfResp = $this->actingAs($designer)->get(route('publications.export', ['publication' => $pub->id, 'format' => 'pdf']));
    $pdfResp->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pdfBinary = $pdfResp->getContent();
    expect($pdfBinary)->toStartWith('%PDF-1.4')
        ->toContain('/DCTDecode')
        ->toContain('/Width 1200')
        ->toContain('/Height 630')
        ->toContain('%%EOF');

    expect(AuditLog::query()->where('event', 'publications.exported')->where('auditable_id', $pub->id)->count())->toBe(3);
});

test('publication inertia pages render for authorised user', function () {
    $user = grantPermissions(User::factory()->create(), 'publications.view', 'publications.create', 'publications.update');

    $pub = Publication::query()->create([
        'code' => 'PUB-2026-0001',
        'title' => 'Materi Uji UI',
        'category' => 'education',
        'preset_key' => 'a4_portrait',
        'width_px' => 1240,
        'height_px' => 1754,
        'aspect_ratio' => '1:1.41',
        'design_data' => config('publications.official_templates.pmi_education_a4.design_data'),
        'version' => 1,
        'status' => 'draft',
    ]);

    $this->actingAs($user)->get(route('publications.index'))->assertOk()->assertInertia(fn ($page) => $page->component('publications/index'));
    $this->actingAs($user)->get(route('publications.create'))->assertOk()->assertInertia(fn ($page) => $page->component('publications/editor'));
    $this->actingAs($user)->get(route('publications.edit', $pub))->assertOk()->assertInertia(fn ($page) => $page->component('publications/editor'));
});
