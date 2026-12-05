<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PublicWebsite\HomeController;
use App\Http\Controllers\PublicWebsite\PublicPageController;
use App\Http\Controllers\PublicWebsite\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Website publik (Blade, SEO-friendly)
|--------------------------------------------------------------------------
*/
Route::get('/', HomeController::class)->name('home');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

Route::controller(PublicPageController::class)->name('public.')->group(function () {
    Route::get('profil', 'profile')->name('profile');
    Route::get('layanan', 'services')->name('services');
    Route::get('syarat-donor', 'requirements')->name('requirements');
    Route::get('jadwal-donor', 'schedules')->name('schedules');
    Route::get('stok-darah', 'stock')->name('stock');
    Route::get('berita', 'news')->name('news');
    Route::get('berita/media/{media}', 'activityMedia')->name('activities.media');
    Route::get('berita/{slug}', 'newsShow')->name('news.show');
    Route::get('kontak', 'contact')->name('contact');
    Route::get('kebijakan-privasi', 'privacy')->name('privacy');
});

/*
|--------------------------------------------------------------------------
| Aplikasi internal (Inertia React)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('dashboard/public-stock', [DashboardController::class, 'updatePublicStock'])->name('dashboard.public-stock.update');
    Route::post('dashboard/public-stock/reset', [DashboardController::class, 'resetPublicStock'])->name('dashboard.public-stock.reset');
    Route::post('dashboard/public-stock/components', [DashboardController::class, 'storeComponent'])->name('dashboard.public-stock.components.store');
});

require __DIR__.'/employees.php';
require __DIR__.'/access.php';
require __DIR__.'/attendance.php';
require __DIR__.'/donor.php';
require __DIR__.'/stock.php';
require __DIR__.'/distribution.php';
require __DIR__.'/messaging.php';
require __DIR__.'/notifications.php';
require __DIR__.'/letters.php';
require __DIR__.'/logistics.php';
require __DIR__.'/finance.php';
require __DIR__.'/targets.php';
require __DIR__.'/publications.php';
require __DIR__.'/reports.php';
require __DIR__.'/system.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
