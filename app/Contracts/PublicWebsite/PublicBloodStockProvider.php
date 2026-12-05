<?php

namespace App\Contracts\PublicWebsite;

use App\Data\PublicWebsite\BloodStockSummary;

/**
 * Sumber data stok darah publik.
 *
 * Implementasi wajib hanya menghitung stok yang sudah dirilis, tersedia,
 * dan belum kedaluwarsa (PRD 8.2). Implementasi berbasis database dibuat
 * pada Task 6; sebelum itu dipakai implementasi kosong.
 */
interface PublicBloodStockProvider
{
    public function summary(): BloodStockSummary;
}
