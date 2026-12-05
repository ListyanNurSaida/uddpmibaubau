<?php

use App\Models\AuditLog;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\ScreeningItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('donor pages render for authorised users', function (string $route, Closure $params, string $component, string $permission) {
    $user = User::factory()->withPermissions($permission)->create();

    $this->actingAs($user)->get(route($route, $params()))->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    'daftar' => ['donors.index', fn () => [], 'donors/index', 'donors.view'],
    'form baru' => ['donors.create', fn () => [], 'donors/form', 'donors.create'],
    'profil' => ['donors.show', fn () => [Donor::factory()->create()], 'donors/show', 'donors.view'],
    'ubah' => ['donors.edit', fn () => [Donor::factory()->create()], 'donors/form', 'donors.update'],
    'duplikat' => ['donors.duplicates', fn () => [], 'donors/duplicates', 'donors.merge'],
    'gabung' => ['donors.merge', fn () => [Donor::factory()->create()], 'donors/merge', 'donors.merge'],
    'skrining' => ['screenings.create', fn () => [Donor::factory()->create()], 'donors/screening', 'donor-screenings.create'],
    'detail skrining' => ['screenings.show', fn () => [DonorScreening::factory()->create()], 'donors/screening-show', 'donor-screenings.view'],
    'daftar donasi' => ['donations.index', fn () => [], 'donations/index', 'donations.view'],
    'form donasi' => ['donations.create', fn () => [DonorScreening::factory()->create()], 'donations/create', 'donations.create'],
    'detail donasi' => ['donations.show', fn () => [Donation::factory()->create()], 'donations/show', 'donations.view'],
    'label' => ['donations.label', fn () => [Donation::factory()->create()], 'donations/label', 'donations.print'],
    'laporan' => ['donors.report', fn () => [], 'donors/report', 'donor-reports.view'],
    'pengaturan skrining' => ['settings.screening-items.index', fn () => [], 'settings-admin/screening-items', 'screening-settings.view'],
]);

test('identity numbers are masked in lists and for users who cannot edit', function () {
    $donor = Donor::factory()->create(['identity_number' => '7472011201900001']);

    $this->actingAs(User::factory()->withPermissions('donors.view')->create())
        ->get(route('donors.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.identity', '••••••••••••0001'));

    $this->actingAs(User::factory()->withPermissions('donors.view')->create())
        ->get(route('donors.show', $donor))
        ->assertInertia(fn (Assert $page) => $page->where('donor.identity_number', '••••••••••••0001')->where('screenings', []));
});

test('reaction details require the reaction permission', function () {
    $donation = Donation::factory()->create();

    $this->actingAs(User::factory()->withPermissions('donations.view')->create())
        ->get(route('donations.show', $donation))
        ->assertInertia(fn (Assert $page) => $page->where('observations', null));
});

test('donor report counts voluntary and replacement donations', function () {
    Donation::factory()->count(3)->create(['started_at' => now()->subDay()]);
    Donation::factory()->create(['category' => 'replacement', 'started_at' => now()->subDay()]);
    Donation::factory()->create(['status' => 'voided', 'started_at' => now()->subDay()]);
    Donation::factory()->create(['started_at' => now()->subMonths(2)]);

    $this->actingAs(User::factory()->withPermissions('donor-reports.view')->create())
        ->get(route('donors.report', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.summary.donations', 4)
            ->where('report.summary.voluntary', 3)
            ->where('report.summary.replacement', 1)
            ->where('report.summary.voided', 1)
            ->has('report.daily', 8));
});

test('report csv export is audited', function () {
    $content = $this->actingAs(User::factory()->withPermissions('donor-reports.export')->create())->get(route('donors.report.export'))->streamedContent();

    expect($content)->toContain('Donor Sukarela')->and(AuditLog::query()->where('event', 'donor_reports.exported')->exists())->toBeTrue();
});

test('screening items can be configured with validated thresholds', function () {
    $admin = User::factory()->withPermissions('screening-settings.create', 'screening-settings.update', 'screening-settings.delete')->create();

    $this->actingAs($admin)->post(route('settings.screening-items.store'), [
        'code' => 'ukur-1', 'section' => 'physical', 'label' => 'Ukuran contoh', 'answer_type' => 'number',
        'attention_below' => 20, 'attention_above' => 10,
    ])->assertSessionHasErrors('attention_above');

    $this->actingAs($admin)->post(route('settings.screening-items.store'), [
        'code' => 'pilih-1', 'section' => 'anamnesis', 'label' => 'Pilihan contoh', 'answer_type' => 'select',
        'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']], 'attention_answer' => 'z',
    ])->assertSessionHasErrors('attention_answer');

    $this->actingAs($admin)->post(route('settings.screening-items.store'), [
        'code' => 'pilih-1', 'section' => 'anamnesis', 'label' => 'Pilihan contoh', 'answer_type' => 'select',
        'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']], 'attention_answer' => 'b', 'sop_reference' => 'SOP uji',
    ])->assertSessionHasNoErrors();

    $item = ScreeningItem::query()->where('code', 'PILIH-1')->firstOrFail();
    expect($item->options)->toBe(['a' => 'A', 'b' => 'B'])->and($item->needsAttention('b'))->toBeTrue();

    $this->actingAs($admin)->delete(route('settings.screening-items.destroy', $item))->assertSessionHasNoErrors();
    expect($item->fresh()->trashed())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'like', 'screening_items.%')->count())->toBe(2);
});
