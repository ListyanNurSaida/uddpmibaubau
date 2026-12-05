<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Format tampilan standar (Bahasa Indonesia, zona waktu aplikasi).
 *
 * Data selalu disimpan dalam zona waktu aplikasi; kelas ini hanya untuk
 * menampilkan nilai kepada pengguna.
 */
class Format
{
    public const LOCALE = 'id';

    /**
     * Contoh: 27 Nov 2026
     */
    public static function date(?CarbonInterface $value, ?string $pattern = null): string
    {
        return $value === null ? '-' : self::localize($value)->translatedFormat($pattern ?? (string) config('udd.date_format', 'j M Y'));
    }

    /**
     * Contoh: 27 Nov 2026, 17:00 WITA
     */
    public static function dateTime(?CarbonInterface $value): string
    {
        if ($value === null) {
            return '-';
        }

        return self::localize($value)->translatedFormat(config('udd.date_format', 'j M Y').', H:i').' '.self::timezoneAbbreviation();
    }

    /**
     * Contoh: 09:00
     */
    public static function time(?CarbonInterface $value): string
    {
        return $value === null ? '-' : self::localize($value)->format('H:i');
    }

    /**
     * Pemisah ribuan titik dan desimal koma. Tidak bergantung ekstensi intl.
     */
    public static function number(int|float $value, int $precision = 0): string
    {
        return number_format($value, $precision, ',', '.');
    }

    public static function currency(int|float $value): string
    {
        return 'Rp '.self::number($value);
    }

    /**
     * Singkatan zona waktu Indonesia (WIB/WITA/WIT) untuk zona aplikasi.
     */
    public static function timezoneAbbreviation(?string $timezone = null): string
    {
        $timezone ??= (string) config('app.timezone');

        return match ($timezone) {
            'Asia/Jakarta', 'Asia/Pontianak' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => Carbon::now($timezone)->format('T'),
        };
    }

    protected static function localize(CarbonInterface $value): CarbonInterface
    {
        return Carbon::instance($value)->setTimezone((string) config('app.timezone'))->locale(self::LOCALE);
    }
}
