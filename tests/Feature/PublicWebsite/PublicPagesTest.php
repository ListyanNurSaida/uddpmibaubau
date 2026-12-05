<?php

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Data\PublicWebsite\BloodGroupStock;
use App\Data\PublicWebsite\BloodStockSummary;
use App\Data\PublicWebsite\DonorScheduleItem;
use App\Enums\StockLevel;
use App\Models\BloodComponent;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Settings\ApplyRuntimeSettings;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

test('every public page renders with seo metadata and shared navigation', function (string $route, string $heading) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee($heading)
        ->assertSee('<link rel="canonical" href="'.route($route).'">', false)
        ->assertSee('property="og:title"', false)
        ->assertSee('content="index, follow"', false)
        ->assertSee(route('public.stock'), false)
        ->assertSee('aria-current="page"', false)
        ->assertDontSee('data-page=', false);
})->with([
    ['public.profile', 'Profil'],
    ['public.services', 'Pelayanan permintaan darah'],
    ['public.requirements', 'Persiapan sebelum donor'],
    ['public.schedules', 'Belum ada jadwal yang dipublikasikan'],
    ['public.stock', 'Data stok belum tersedia'],
    ['public.news', 'Belum ada berita yang dipublikasikan'],
    ['public.contact', 'Kontak resmi akan segera diperbarui'],
]);

test('requirements page shows no clinical numbers until filled from the SOP', function () {
    $this->get(route('public.requirements'))
        ->assertSee('mengikuti ketentuan dan SOP')
        ->assertSee('ditetapkan oleh petugas')
        ->assertDontSee(' kg')
        ->assertDontSee('g/dL');

    config(['udd.website.requirements' => ['Berusia sesuai ketentuan SOP UDD']]);
    $this->get(route('public.requirements'))->assertSee('Berusia sesuai ketentuan SOP UDD')->assertDontSee('mengikuti ketentuan dan SOP');
});

test('stock page shows aggregates per component without bag identities', function () {
    LabParameter::factory()->create();
    $prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells', 'attributes' => ['show_public' => 'yes']]);
    BloodComponent::factory()->released()->count(3)->sequence(fn ($s) => ['component_number' => "SECRET-BAG-{$s->index}"])->create(['component_type_id' => $prc->id, 'abo' => 'B', 'rh' => 'POS']);

    $this->get(route('public.stock'))
        ->assertOk()
        ->assertSee('Rincian per komponen')
        ->assertSee('3 Kantong')
        ->assertSee('PRC')
        ->assertSee('Diperbarui')
        ->assertSee('bukan jaminan ketersediaan')
        ->assertDontSee('SECRET-BAG');
});

test('stock page renders provider data with levels', function () {
    $this->app->bind(PublicBloodStockProvider::class, fn () => new class implements PublicBloodStockProvider
    {
        public function summary(): BloodStockSummary
        {
            return new BloodStockSummary([new BloodGroupStock('O+', 12, StockLevel::Safe, ['PRC' => 10, 'TC' => 2])], Carbon::now());
        }
    });

    $this->get(route('public.stock'))->assertSee('O+')->assertSee('12 Kantong')->assertSee('Aman')->assertSee('TC');
});

test('schedule page groups upcoming schedules by month', function () {
    $this->app->bind(DonorScheduleProvider::class, fn () => new class implements DonorScheduleProvider
    {
        public function upcoming(int $limit = 3): array
        {
            $date = Carbon::parse('2026-12-05 08:00');

            return [new DonorScheduleItem('Masjid Agung Uji', $date, $date->copy()->setTime(12, 0), 'Jl. Uji No. 1')];
        }
    });

    $this->get(route('public.schedules'))->assertSee('Desember 2026')->assertSee('Masjid Agung Uji')->assertSee('Jl. Uji No. 1')->assertSee('08:00 – 12:00');
});

test('website content can be edited by authorised staff and appears on public pages', function () {
    $editor = User::factory()->withPermissions('website-content.view', 'website-content.update')->create();

    $this->actingAs($editor)->put(route('settings.website.update'), [
        'about' => "Paragraf pertama.\n\nParagraf kedua.",
        'vision' => 'Menjadi UDD terpercaya',
        'mission' => "- Misi satu\nMisi dua",
        'services' => "Donor darah | Pelayanan donor harian\nKonseling",
        'requirements' => 'Sehat jasmani',
        'preparation' => 'Tidur cukup',
    ])->assertSessionHasNoErrors();

    // Request berikutnya di production membaca ulang pengaturan saat boot.
    app(ApplyRuntimeSettings::class)->apply();

    $this->get(route('public.profile'))->assertSee('Paragraf kedua.')->assertSee('Menjadi UDD terpercaya')->assertSee('Misi satu');
    $this->get(route('public.services'))->assertSee('Pelayanan donor harian')->assertSee('Konseling');
    $this->get(route('public.requirements'))->assertSee('Sehat jasmani');

    $this->actingAs($editor)->get(route('settings.website.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('settings-admin/website')->where('content.services', "Donor darah | Pelayanan donor harian\nKonseling"));

    $viewer = User::factory()->withPermissions('website-content.view')->create();
    $this->actingAs($viewer)->put(route('settings.website.update'), ['about' => 'x'])->assertForbidden();
});

test('sitemap lists every indexable public page and robots blocks internal areas', function () {
    $response = $this->get(route('sitemap'))->assertOk();

    foreach (['public.stock', 'public.schedules', 'public.requirements', 'public.contact', 'public.blood-request.create'] as $route) {
        $response->assertSee('<loc>'.route($route).'</loc>', false);
    }

    $response->assertDontSee('status');
    expect(file_get_contents(public_path('robots.txt')))->toContain('Disallow: /portal')->toContain('Disallow: /permintaan-darah/status');
});

test('ampersands in page titles are escaped exactly once', function () {
    $this->get(route('public.requirements'))->assertSee('Alur &amp; Syarat Donor', false)->assertDontSee('&amp;amp;', false);
    $this->get(route('public.news'))->assertSee('<title>Berita &amp; Kegiatan', false)->assertDontSee('&amp;amp;', false);
});

test('public stock matrix can be configured and input from the dashboard', function () {
    $admin = User::factory()->superAdmin()->create();
    $wb = ReferenceItem::query()->firstOrCreate(
        ['type' => 'blood-components', 'code' => 'WB'],
        ['name' => 'Whole Blood', 'attributes' => ['show_public' => 'yes']],
    );

    $this->actingAs($admin)->post(route('dashboard.public-stock.components.store'), [
        'code' => 'PRC',
        'name' => 'Packed Red Cell',
        'show_public' => true,
    ])->assertSessionHasNoErrors();

    $prc = ReferenceItem::query()->where('type', 'blood-components')->where('code', 'PRC')->firstOrFail();

    $this->actingAs($admin)->post(route('dashboard.public-stock.update'), [
        'rows' => [
            ['id' => $wb->id, 'show_public' => true, 'A' => 4, 'B' => 3, 'O' => 14, 'AB' => 2],
            ['id' => $prc->id, 'show_public' => true, 'A' => 3383, 'B' => 3582, 'O' => 4774, 'AB' => 885],
        ],
    ])->assertSessionHasNoErrors();

    $this->get(route('public.stock'))
        ->assertOk()
        ->assertSee('STOK DARAH per:')
        ->assertSee('JENIS KOMPONEN')
        ->assertSee('GOL A')
        ->assertSee('GOL B')
        ->assertSee('GOL O')
        ->assertSee('GOL AB')
        ->assertSee('JUMLAH')
        ->assertSee('Whole Blood')
        ->assertSee('Packed Red Cell')
        ->assertSee('3.383')
        ->assertSee('12.624')
        ->assertSee('23');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('3.387 Kantong');

    $this->actingAs($admin)->post(route('dashboard.public-stock.reset'))->assertSessionHasNoErrors();
    $this->get(route('public.stock'))->assertDontSee('12.624');

    $viewer = User::factory()->withPermissions('dashboard.view')->create();
    $this->actingAs($viewer)->post(route('dashboard.public-stock.update'), [
        'rows' => [['id' => $wb->id, 'show_public' => true, 'A' => 1, 'B' => 1, 'O' => 1, 'AB' => 1]],
    ])->assertForbidden();
});
