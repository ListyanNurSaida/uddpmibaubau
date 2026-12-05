<?php

use App\Models\Activity;
use App\Models\ActivityMedia;
use App\Models\ReferenceItem;
use App\Models\TargetPeriod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

test('activity routes enforce authorization', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('activities.index'))->assertForbidden();
    $this->actingAs($user)->get(route('activities.report'))->assertForbidden();
    $this->actingAs($user)->post(route('activities.store'), [])->assertForbidden();
    $this->actingAs($user)->get(route('activities.export'))->assertForbidden();
});

test('activity workflow, gallery consent, and public landing visibility work end to end', function () {
    Storage::fake('local');

    $creator = grantPermissions(User::factory()->create(), 'activities.view', 'activities.create', 'activities.update', 'activities.export');
    $approver = grantPermissions(User::factory()->create(), 'activities.view', 'activities.approve', 'activities.reject');

    $category = ReferenceItem::query()->create(['type' => 'activity-categories', 'code' => 'MU', 'name' => 'Mobil Unit']);
    $period = TargetPeriod::query()->create([
        'code' => '2026-12',
        'name' => 'Desember 2026',
        'period_type' => 'monthly',
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'week_starts_on' => 1,
        'status' => 'open',
    ]);

    $starts = Carbon::now()->addDays(2)->setTime(9, 0);
    $ends = Carbon::now()->addDays(2)->setTime(13, 0);

    $this->actingAs($creator)->post(route('activities.store'), [
        'title' => 'Donor Darah Kantor Wali Kota Baubau',
        'category_id' => $category->id,
        'target_period_id' => $period->id,
        'activity_type' => 'donor_drive',
        'is_donor_schedule' => true,
        'starts_at' => $starts->format('Y-m-d H:i:s'),
        'ends_at' => $ends->format('Y-m-d H:i:s'),
        'location_name' => 'Halaman Kantor Wali Kota',
        'address' => 'Jl. Raya Palagimata',
        'target_participants' => 80,
        'actual_participants' => 75,
        'target_bags' => 60,
        'actual_bags' => 58,
        'description' => 'Kegiatan donor darah sukarela bersama ASN.',
        'show_on_landing' => true,
    ])->assertRedirect();

    $activity = Activity::query()->firstOrFail();
    expect($activity->status)->toBe('draft')->and($activity->code)->toStartWith('KEG-');

    // Unggah 2 foto: foto pertama tanpa persetujuan publik, foto kedua dengan persetujuan publik
    $this->actingAs($creator)->post(route('activities.media.store', $activity), [
        'files' => [UploadedFile::fake()->image('private.jpg')],
        'caption' => 'Foto belum disetujui publik',
        'publication_approved' => false,
    ])->assertRedirect();

    $this->actingAs($creator)->post(route('activities.media.store', $activity), [
        'files' => [UploadedFile::fake()->image('public.jpg')],
        'caption' => 'Foto disetujui publik',
        'publication_approved' => true,
        'consent_note' => 'Persetujuan peserta diperoleh',
    ])->assertRedirect();

    [$privateMedia, $publicMedia] = $activity->media()->orderBy('id')->get()->all();

    // Sebelum terbit, tidak tampil di landing page / berita / jadwal / media publik
    $this->get(route('home'))->assertDontSee('Donor Darah Kantor Wali Kota Baubau')->assertDontSee('Halaman Kantor Wali Kota');
    $this->get(route('public.news.show', $activity->slug))->assertNotFound();
    $this->get(route('public.activities.media', $publicMedia))->assertNotFound();

    // Ajukan & terbitkan
    $this->actingAs($creator)->post(route('activities.submit', $activity))->assertRedirect();
    $this->actingAs($approver)->post(route('activities.publish', $activity), ['note' => 'Siap tayang'])->assertRedirect();

    expect($activity->fresh()->status)->toBe('published');

    // Setelah terbit: tampil di landing page, berita, detail berita, dan jadwal donor
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Donor Darah Kantor Wali Kota Baubau')
        ->assertSee('Halaman Kantor Wali Kota');

    $this->get(route('public.schedules'))->assertOk()->assertSee('Halaman Kantor Wali Kota');
    $this->get(route('public.news'))->assertOk()->assertSee('Donor Darah Kantor Wali Kota Baubau');
    $this->get(route('public.news.show', $activity->slug))
        ->assertOk()
        ->assertSee('Foto disetujui publik')
        ->assertDontSee('Foto belum disetujui publik');

    // Foto tanpa persetujuan tetap diblokir di route publik, foto berpersetujuan bisa diakses
    $this->get(route('public.activities.media', $privateMedia))->assertNotFound();
    $this->get(route('public.activities.media', $publicMedia))->assertOk();

    // Reorder & set sampul
    $this->actingAs($creator)->post(route('activities.media.reorder', $activity), [
        'ordered_ids' => [$publicMedia->id, $privateMedia->id],
    ])->assertRedirect();
    $this->actingAs($creator)->put(route('activities.media.update', $publicMedia), [
        'is_cover' => true,
    ])->assertRedirect();

    expect($publicMedia->fresh()->is_cover)->toBeTrue()
        ->and($privateMedia->fresh()->is_cover)->toBeFalse()
        ->and($publicMedia->fresh()->sort_order)->toBe(1);

    // Ekspor daftar & laporan kegiatan
    $export = $this->actingAs($creator)->get(route('activities.export'));
    $export->assertOk();
    expect($export->streamedContent())->toContain('Donor Darah Kantor Wali Kota Baubau');

    $reportExport = $this->actingAs($creator)->get(route('activities.report.export', [
        'from' => $starts->copy()->subDay()->toDateString(),
        'to' => $starts->copy()->addDay()->toDateString(),
    ]));
    $reportExport->assertOk();
    expect($reportExport->streamedContent())->toContain('Donor Darah Kantor Wali Kota Baubau');
});

test('approving activity media for publication requires consent note and archiving locks edits', function () {
    Storage::fake('local');

    $creator = grantPermissions(User::factory()->create(), 'activities.view', 'activities.create', 'activities.update');
    $approver = grantPermissions(User::factory()->create(), 'activities.view', 'activities.approve', 'activities.reject');

    $activity = Activity::query()->create([
        'code' => 'KEG-2026-0099',
        'title' => 'Edukasi Donor Remaja',
        'slug' => 'edukasi-donor-remaja',
        'activity_type' => 'education',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'location_name' => 'SMAN 1 Baubau',
        'status' => 'draft',
    ]);

    $media = ActivityMedia::query()->create([
        'activity_id' => $activity->id,
        'path' => 'activities/1/test.jpg',
        'original_name' => 'test.jpg',
        'sort_order' => 1,
        'publication_approved' => false,
    ]);

    $this->actingAs($creator)->put(route('activities.media.update', $media), [
        'publication_approved' => true,
        'consent_note' => '',
    ])->assertSessionHasErrors('consent_note');

    // Submit -> Publish -> Archive
    $this->actingAs($creator)->post(route('activities.submit', $activity))->assertRedirect();
    $this->actingAs($approver)->post(route('activities.publish', $activity))->assertRedirect();
    $this->actingAs($approver)->post(route('activities.archive', $activity))->assertRedirect();

    expect($activity->fresh()->status)->toBe('archived');

    $this->actingAs($creator)->put(route('activities.update', $activity), [
        'title' => 'Ubah Setelah Arsip',
        'activity_type' => 'education',
        'starts_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'ends_at' => now()->addDay()->addHours(2)->format('Y-m-d H:i:s'),
        'location_name' => 'SMAN 1 Baubau',
    ])->assertSessionHasErrors('activity');
});

test('activity inertia pages render for authorised user', function () {
    $user = grantPermissions(User::factory()->create(), 'activities.view', 'activities.create', 'activities.update');

    $activity = Activity::query()->create([
        'code' => 'KEG-2026-0100', 'title' => 'Kegiatan UI', 'slug' => 'kegiatan-ui',
        'activity_type' => 'education', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
        'location_name' => 'Aula UDD', 'status' => 'draft',
    ]);

    $this->actingAs($user)->get(route('activities.index'))->assertOk()->assertInertia(fn ($page) => $page->component('activities/index'));
    $this->actingAs($user)->get(route('activities.create'))->assertOk()->assertInertia(fn ($page) => $page->component('activities/form'));
    $this->actingAs($user)->get(route('activities.show', $activity))->assertOk()->assertInertia(fn ($page) => $page->component('activities/show'));
    $this->actingAs($user)->get(route('activities.edit', $activity))->assertOk()->assertInertia(fn ($page) => $page->component('activities/form'));
    $this->actingAs($user)->get(route('activities.report'))->assertOk()->assertInertia(fn ($page) => $page->component('activities/report'));
});
