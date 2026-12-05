<?php

namespace App\Services\PublicWebsite;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Data\PublicWebsite\BloodStockSummary;

/**
 * Implementasi bawaan sebelum modul stok, jadwal, dan kegiatan tersedia.
 *
 * Sengaja mengembalikan data kosong agar landing page menampilkan empty
 * state, bukan angka stok yang tidak tervalidasi.
 */
class EmptyPublicWebsiteProvider implements DonorScheduleProvider, PublicBloodStockProvider, PublicNewsProvider
{
    public function summary(): BloodStockSummary
    {
        return BloodStockSummary::empty();
    }

    public function upcoming(int $limit = 3): array
    {
        return [];
    }

    public function latest(int $limit = 3): array
    {
        return [];
    }
}
