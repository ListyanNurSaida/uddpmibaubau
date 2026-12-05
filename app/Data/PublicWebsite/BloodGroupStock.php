<?php

namespace App\Data\PublicWebsite;

use App\Enums\StockLevel;

/**
 * Ringkasan stok publik untuk satu golongan darah.
 *
 * Hanya berisi angka agregat dari stok yang sudah dirilis dan tersedia.
 * Tidak boleh memuat nomor kantong, identitas donor, maupun data pasien.
 */
final readonly class BloodGroupStock
{
    /**
     * @param  array<string, int>  $components  Jumlah per komponen, contoh ['WB' => 10, 'PRC' => 20].
     */
    public function __construct(
        public string $bloodGroup,
        public int $totalBags,
        public StockLevel $level,
        public array $components = [],
    ) {}
}
