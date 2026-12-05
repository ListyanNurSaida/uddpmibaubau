<?php

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Data\PublicWebsite\BloodGroupStock;
use App\Data\PublicWebsite\BloodStockSummary;
use App\Data\PublicWebsite\DonorScheduleItem;
use App\Enums\StockLevel;
use App\Providers\AppServiceProvider;
use App\Services\PublicWebsite\DatabaseDonorScheduleProvider;
use App\Services\PublicWebsite\DatabasePublicBloodStockProvider;
use App\Services\PublicWebsite\DatabasePublicNewsProvider;
use App\Services\PublicWebsite\SamplePublicWebsiteProvider;
use Illuminate\Support\Carbon;

test('home page is rendered with blade and seo metadata', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertViewIs('public.home')
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
        ->assertSee('property="og:title"', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('Donor Darah:', false)
        ->assertSee('Manfaat Donor Darah')
        ->assertDontSee('4 Langkah Mudah Menjadi Pendonor')
        ->assertDontSee('data-page=', false);
});

test('home page shows empty states instead of unvalidated stock data', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Data stok belum tersedia')
        ->assertSee('Belum ada jadwal terdekat')
        ->assertSee('Belum ada berita yang dipublikasikan')
        ->assertDontSee('Data contoh');
});

test('sample landing data is never used outside the local environment', function () {
    config(['udd.landing_demo_data' => true]);
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->register();

    // Stok, jadwal, dan berita publik selalu dari data tervalidasi di database; tidak pernah data contoh.
    expect(app(PublicBloodStockProvider::class))->toBeInstanceOf(DatabasePublicBloodStockProvider::class)
        ->and(app(PublicBloodStockProvider::class))->not->toBeInstanceOf(SamplePublicWebsiteProvider::class)
        ->and(app(DonorScheduleProvider::class))->toBeInstanceOf(DatabaseDonorScheduleProvider::class)
        ->and(app(PublicNewsProvider::class))->toBeInstanceOf(DatabasePublicNewsProvider::class);
});

test('home page renders aggregated stock and schedules from providers', function () {
    $this->app->bind(PublicBloodStockProvider::class, fn () => new class implements PublicBloodStockProvider
    {
        public function summary(): BloodStockSummary
        {
            return new BloodStockSummary(
                groups: [new BloodGroupStock('AB', 7, StockLevel::Critical, ['PRC' => 7])],
                updatedAt: Carbon::now(),
            );
        }
    });

    $this->app->bind(DonorScheduleProvider::class, fn () => new class implements DonorScheduleProvider
    {
        public function upcoming(int $limit = 3): array
        {
            $date = Carbon::parse('2026-11-28 09:00');

            return [new DonorScheduleItem('Kantor Kelurahan Uji', $date, $date->copy()->setTime(14, 0))];
        }
    });

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('7 Kantong')
        ->assertSee('Kritis')
        ->assertSee('Kantor Kelurahan Uji')
        ->assertSee('09:00 – 14:00')
        ->assertSee('Konfirmasi akhir dilakukan oleh petugas UDD.')
        ->assertDontSee('Data stok belum tersedia');
});

test('emergency call to action uses the configured phone number only', function () {
    $this->get(route('home'))->assertDontSee('href="tel:', false);

    config(['udd.emergency_phone' => '0402 123 456']);

    $this->get(route('home'))->assertSee('href="tel:0402123456"', false);
});
