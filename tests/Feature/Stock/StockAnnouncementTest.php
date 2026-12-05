<?php

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\StockAnnouncement;
use App\Models\StockThreshold;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    LabParameter::factory()->create();
    $this->prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    $this->tc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'TC'], ['name' => 'Thrombocyte Concentrate']);

    $this->staff = User::factory()->withPermissions(
        'stock-announcements.view',
        'stock-announcements.create',
        'stock-announcements.update',
        'publications.view',
        'publications.create',
    )->create(['name' => 'Petugas Stok']);

    $this->chief = User::factory()->withPermissions(
        'stock-announcements.view',
        'stock-announcements.approve',
        'stock-announcements.reject',
        'stock-announcements.archive',
    )->create(['name' => 'Kepala UDD']);
});

function validAnnouncementPayload(array $overrides = []): array
{
    return [
        'title' => 'Informasi Ketersediaan dan Kebutuhan Stok Darah',
        'blood_groups' => ['O+', 'AB+'],
        'component_type_ids' => [test()->prc->id],
        'target_bags' => 5,
        'message' => 'Stok komponen PRC untuk golongan O+ dan AB+ saat ini memerlukan peningkatan cadangan untuk pelayanan rumah sakit minggu ini.',
        'voluntary_call' => 'Partisipasi Anda bersifat sukarela sesuai syarat kesehatan pendonor. Silakan hadir pada jadwal donor resmi UDD.',
        'location' => 'Markas UDD PMI Kota Baubau',
        'include_schedules' => true,
        'schedule_ids' => [],
        'official_contact_label' => 'UDD PMI Baubau',
        'official_contact_phone' => '0402-123456',
        'official_contact_whatsapp' => '081234567890',
        'starts_at' => now()->subHour()->format('Y-m-d H:i:s'),
        'ends_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
        'auto_deactivate_when_fulfilled' => false,
        ...$overrides,
    ];
}

test('stock announcement pages enforce permissions and reject manipulative or begging language', function () {
    $guestUser = User::factory()->create();
    $this->actingAs($guestUser)->get(route('stock.announcements.index'))->assertForbidden();
    $this->actingAs($guestUser)->get(route('stock.announcements.create'))->assertForbidden();

    $this->actingAs($this->staff)
        ->post(route('stock.announcements.store'), validAnnouncementPayload([
            'message' => 'Tolong sekali bantu kami, kami mengemis belas kasihan Anda agar segera donor hari ini.',
        ]))
        ->assertSessionHasErrors('message');

    expect(StockAnnouncement::query()->count())->toBe(0);
});

test('announcements require approval before appearing on landing page, stock page, and publication studio', function () {
    $schedule = Activity::query()->create([
        'code' => 'ACT-SA-01',
        'title' => 'Mobil Unit Pelataran Kotamara',
        'slug' => 'mobil-unit-pelataran-kotamara',
        'activity_type' => 'mobile_unit',
        'location_name' => 'Kotamara Baubau',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(4),
        'status' => 'published',
        'is_donor_schedule' => true,
        'show_on_landing' => true,
        'created_by' => $this->staff->id,
    ]);

    $this->actingAs($this->staff)
        ->post(route('stock.announcements.store'), validAnnouncementPayload(['schedule_ids' => [$schedule->id]]))
        ->assertRedirect();

    $announcement = StockAnnouncement::query()->firstOrFail();

    // Draft tidak boleh tampil di halaman publik
    $this->get(route('home'))->assertOk()->assertDontSee($announcement->code);
    $this->get(route('public.stock'))->assertOk()->assertDontSee($announcement->code);

    // Ajukan persetujuan
    $this->actingAs($this->staff)->post(route('stock.announcements.submit', $announcement))->assertRedirect();
    expect($announcement->fresh()->status)->toBe('pending_approval');

    // Tetap belum tampil sebelum disetujui pejabat
    $this->get(route('home'))->assertOk()->assertDontSee($announcement->code);

    // Disetujui oleh Kepala UDD (four-eyes)
    $this->actingAs($this->chief)
        ->post(route('stock.announcements.approve', $announcement), ['note' => 'Bahasa informatif dan jadwal terverifikasi'])
        ->assertRedirect();

    expect($announcement->fresh()->status)->toBe('approved');

    // Tampil di landing page & halaman stok publik lengkap dengan jadwal & kontak resmi
    $this->get(route('home'))
        ->assertOk()
        ->assertSee($announcement->title)
        ->assertSee('O+')
        ->assertSee('AB+')
        ->assertSee('PRC')
        ->assertSee('Mobil Unit Pelataran Kotamara')
        ->assertSee('0402-123456');

    $this->get(route('public.stock'))
        ->assertOk()
        ->assertSee($announcement->title);

    // Terhubung ke Studio Publikasi (daftar + pratinjau pembuatan poster dari pengumuman)
    $this->actingAs($this->staff)
        ->get(route('publications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('publications/index')
            ->has('activeAnnouncements', 1)
            ->where('activeAnnouncements.0.id', $announcement->id));

    $this->actingAs($this->staff)
        ->get(route('publications.create', ['template' => 'pmi_urgent_need', 'announcement_id' => $announcement->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('publications/editor')
            ->where('initial.category', 'stock_need')
            ->where('initial.title', $announcement->title)
            ->where('initial.design_data.headline', $announcement->title));
});

test('expired announcements automatically deactivate and remove themselves from public display', function () {
    $this->actingAs($this->staff)->post(route('stock.announcements.store'), validAnnouncementPayload([
        'starts_at' => now()->subDays(5)->format('Y-m-d H:i:s'),
        'ends_at' => now()->subMinute()->format('Y-m-d H:i:s'),
    ]))->assertRedirect();

    $announcement = StockAnnouncement::query()->firstOrFail();
    $this->actingAs($this->staff)->post(route('stock.announcements.submit', $announcement));
    $this->actingAs($this->chief)->post(route('stock.announcements.approve', $announcement));

    $this->artisan('stock:expire-announcements')->assertSuccessful();

    expect($announcement->fresh()->status)->toBe('expired')
        ->and(AuditLog::query()->where('event', 'stock_announcements.auto_expired')->exists())->toBeTrue();

    $this->get(route('home'))->assertOk()->assertDontSee($announcement->code);
});

test('fulfilled stock flags announcement for review and allows keeping or archiving', function () {
    StockThreshold::query()->create(['abo' => 'O', 'component_type_id' => null, 'critical_below' => 2, 'low_below' => 3]);

    $this->actingAs($this->staff)->post(route('stock.announcements.store'), validAnnouncementPayload([
        'blood_groups' => ['O+'],
        'component_type_ids' => [$this->prc->id],
        'target_bags' => 2,
        'auto_deactivate_when_fulfilled' => false,
    ]))->assertRedirect();

    $announcement = StockAnnouncement::query()->firstOrFail();
    $this->actingAs($this->staff)->post(route('stock.announcements.submit', $announcement));
    $this->actingAs($this->chief)->post(route('stock.announcements.approve', $announcement));

    // Tambah 2 kantong rilis O+ PRC sehingga target terpenuhi
    BloodComponent::factory()->released()->count(2)->sequence(fn ($s) => ['component_number' => "FUL-{$s->index}"])
        ->create(['component_type_id' => $this->prc->id, 'abo' => 'O', 'rh' => 'POS']);

    $this->artisan('stock:expire-announcements')->assertSuccessful();

    $announcement->refresh();
    expect($announcement->status)->toBe('needs_review')
        ->and($announcement->fulfilled_at)->not->toBeNull();

    // Tinjau keputusan: arsipkan pengumuman
    $this->actingAs($this->chief)
        ->post(route('stock.announcements.review', $announcement), ['decision' => 'archive', 'note' => 'Stok O+ sudah kembali aman'])
        ->assertRedirect();

    expect($announcement->fresh()->status)->toBe('archived');

    // Uji mode auto_deactivate_when_fulfilled = true
    $this->actingAs($this->staff)->post(route('stock.announcements.store'), validAnnouncementPayload([
        'title' => 'Pembaruan Ketersediaan Darah',
        'blood_groups' => ['O+'],
        'component_type_ids' => [$this->prc->id],
        'target_bags' => 2,
        'auto_deactivate_when_fulfilled' => true,
    ]))->assertRedirect();

    $auto = StockAnnouncement::query()->latest('id')->firstOrFail();
    $this->actingAs($this->staff)->post(route('stock.announcements.submit', $auto));
    $this->actingAs($this->chief)->post(route('stock.announcements.approve', $auto));

    $this->artisan('stock:expire-announcements')->assertSuccessful();
    expect($auto->fresh()->status)->toBe('archived');
});
