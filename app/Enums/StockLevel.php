<?php

namespace App\Enums;

/**
 * Indikator ketersediaan stok darah untuk tampilan publik.
 *
 * Ambang batas (jumlah kantong) ditentukan oleh pengaturan ambang stok UDD
 * (Task 6 & 18), bukan oleh enum ini.
 */
enum StockLevel: string
{
    case Safe = 'safe';
    case Low = 'low';
    case Critical = 'critical';

    /** Ambang belum dikonfigurasi: hanya jumlah yang ditampilkan. */
    case Available = 'available';

    public function label(): string
    {
        return match ($this) {
            self::Safe => 'Aman',
            self::Low => 'Menipis',
            self::Critical => 'Kritis',
            self::Available => 'Tersedia',
        };
    }
}
