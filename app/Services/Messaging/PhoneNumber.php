<?php

namespace App\Services\Messaging;

/**
 * Normalisasi & penyamaran nomor telepon Indonesia.
 */
class PhoneNumber
{
    /**
     * 0812-3456-7890 / +62 812… / 62812… => 6281234567890. Null bila tidak valid.
     */
    public static function international(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^62\d{8,13}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * 6281234567890 => +62 •••• •••• 7890
     */
    public static function mask(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) < 6) {
            return '••••';
        }

        $prefix = str_starts_with($digits, '62') ? '+62 ' : '';

        return $prefix.'•••• •••• '.substr($digits, -4);
    }
}
