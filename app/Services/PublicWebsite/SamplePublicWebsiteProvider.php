<?php

namespace App\Services\PublicWebsite;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Data\PublicWebsite\BloodGroupStock;
use App\Data\PublicWebsite\BloodStockSummary;
use App\Data\PublicWebsite\DonorScheduleItem;
use App\Data\PublicWebsite\NewsItem;
use App\Enums\StockLevel;
use Illuminate\Support\Carbon;

/**
 * Data contoh untuk meninjau tampilan landing page di lingkungan lokal.
 *
 * Seluruh item ditandai isSample sehingga tampilan memberi label
 * "Data contoh". Tidak pernah terdaftar di staging/production.
 */
class SamplePublicWebsiteProvider implements DonorScheduleProvider, PublicBloodStockProvider, PublicNewsProvider
{
    public function summary(): BloodStockSummary
    {
        return new BloodStockSummary(
            groups: [
                new BloodGroupStock('A', 42, StockLevel::Safe, ['WB' => 6, 'PRC' => 30, 'TC' => 6]),
                new BloodGroupStock('B', 18, StockLevel::Low, ['WB' => 3, 'PRC' => 12, 'TC' => 3]),
                new BloodGroupStock('O', 56, StockLevel::Safe, ['WB' => 8, 'PRC' => 40, 'TC' => 8]),
                new BloodGroupStock('AB', 5, StockLevel::Critical, ['WB' => 0, 'PRC' => 4, 'TC' => 1]),
            ],
            updatedAt: Carbon::now()->setTime(17, 0),
            isSample: true,
        );
    }

    public function upcoming(int $limit = 3): array
    {
        $tomorrow = Carbon::tomorrow();

        return array_slice([
            new DonorScheduleItem('Lokasi Contoh A', $tomorrow->copy()->setTime(9, 0), $tomorrow->copy()->setTime(14, 0), isSample: true),
            new DonorScheduleItem('Lokasi Contoh B', $tomorrow->copy()->addDays(2)->setTime(8, 0), $tomorrow->copy()->addDays(2)->setTime(12, 0), isSample: true),
            new DonorScheduleItem('Lokasi Contoh C', $tomorrow->copy()->addDays(5)->setTime(9, 0), $tomorrow->copy()->addDays(5)->setTime(13, 0), isSample: true),
        ], 0, $limit);
    }

    public function latest(int $limit = 3): array
    {
        $today = Carbon::today();

        return array_slice([
            new NewsItem('Judul berita contoh pertama', 'Ringkasan singkat kegiatan akan tampil di sini setelah modul Kegiatan & Publikasi aktif.', $today->copy()->subDays(1), category: 'Kegiatan', isSample: true),
            new NewsItem('Judul berita contoh kedua', 'Dokumentasi kegiatan yang telah disetujui petugas akan ditampilkan dalam kartu seperti ini.', $today->copy()->subDays(4), category: 'Edukasi', isSample: true),
            new NewsItem('Judul berita contoh ketiga', 'Kartu berita menampilkan foto sampul, kategori, tanggal, dan ringkasan.', $today->copy()->subDays(9), category: 'Pengumuman', isSample: true),
        ], 0, $limit);
    }
}
