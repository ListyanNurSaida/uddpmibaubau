<?php

namespace App\Services\Letters;

use App\Models\ReferenceItem;
use App\Services\Numbering\SequenceRow;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Penomoran surat: atomik (baris number_sequences dikunci di dalam transaksi),
 * tidak pernah menggunakan ulang nomor, dan pola dapat dikonfigurasi.
 */
class LetterNumberService
{
    protected const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * Nomor final surat keluar. Wajib dipanggil di dalam transaksi penerbitan.
     *
     * @param  Closure(string): bool  $taken
     */
    public function nextOutgoing(?ReferenceItem $category, Carbon $at, Closure $taken): string
    {
        $format = $this->outgoingFormat($category);
        $reset = (string) config('udd.letters.outgoing_reset', 'year');
        $key = 'letter-out'.($reset === 'year_category' ? ':'.($category?->id ?? 0) : '');

        return $this->next($key, $this->period($reset, $at), fn (int $value) => $this->format($format, $at, $value, $category), $taken);
    }

    /**
     * Nomor agenda surat masuk (terpisah dari nomor surat pengirim).
     *
     * @param  Closure(string): bool  $taken
     */
    public function nextIncoming(Carbon $at, Closure $taken): string
    {
        $format = (string) config('udd.letters.incoming_format');
        $reset = (string) config('udd.letters.incoming_reset', 'year');

        return $this->next('letter-in', $this->period($reset, $at), fn (int $value) => $this->format($format, $at, $value, null), $taken);
    }

    /**
     * Pratinjau tanpa menaikkan penghitung (nomor final bisa berbeda saat terbit).
     */
    public function previewOutgoing(?ReferenceItem $category, ?Carbon $at = null): string
    {
        $at ??= now();
        $reset = (string) config('udd.letters.outgoing_reset', 'year');
        $key = 'letter-out'.($reset === 'year_category' ? ':'.($category?->id ?? 0) : '');
        $last = (int) DB::table('number_sequences')->where('key', $key)->where('period', $this->period($reset, $at))->value('last_value');

        return $this->format($this->outgoingFormat($category), $at, $last + 1, $category);
    }

    public function format(string $format, Carbon $at, int $value, ?ReferenceItem $category): string
    {
        if (! self::validFormat($format)) {
            throw new InvalidArgumentException('Pola nomor surat wajib memuat {SEQ:n}.');
        }

        $result = strtr($format, [
            '{KODE}' => $category ? (string) (($category->attributes['classification_code'] ?? null) ?: $category->code) : 'UM',
            '{UDD}' => (string) (config('udd.code') ?: 'UDD-PMI'),
            '{TAHUN}' => $at->format('Y'),
            '{YYYY}' => $at->format('Y'),
            '{TAHUN2}' => $at->format('y'),
            '{YY}' => $at->format('y'),
            '{BULAN}' => $at->format('m'),
            '{MM}' => $at->format('m'),
            '{TANGGAL}' => $at->format('d'),
            '{DD}' => $at->format('d'),
            '{BULAN_ROMAWI}' => self::ROMAN[(int) $at->format('n')],
            '{ROMAWI}' => self::ROMAN[(int) $at->format('n')],
        ]);

        return (string) preg_replace_callback('/\{SEQ:(\d{1,2})\}/', fn (array $match) => str_pad((string) $value, (int) $match[1], '0', STR_PAD_LEFT), $result);
    }

    public static function validFormat(?string $format): bool
    {
        return is_string($format) && preg_match('/\{SEQ:(\d{1,2})\}/', $format) === 1 && strlen($format) <= 100;
    }

    protected function outgoingFormat(?ReferenceItem $category): string
    {
        $custom = $category?->attributes['number_format'] ?? null;

        return self::validFormat($custom) ? $custom : (string) config('udd.letters.outgoing_format');
    }

    protected function period(string $reset, Carbon $at): string
    {
        return match ($reset) {
            'month' => $at->format('Ym'),
            'never' => 'all',
            default => $at->format('Y'),
        };
    }

    /**
     * @param  Closure(int): string  $render
     * @param  Closure(string): bool  $taken
     */
    protected function next(string $key, string $period, Closure $render, Closure $taken): string
    {
        return DB::transaction(function () use ($key, $period, $render, $taken): string {
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $row = SequenceRow::lock($key, $period);
                $value = (int) $row->last_value + 1;
                DB::table('number_sequences')->where('id', $row->id)->update(['last_value' => $value, 'updated_at' => now()]);
                $number = $render($value);

                // Lewati nomor yang sudah ada (mis. setelah pola diubah); nomor tidak pernah dipakai ulang.
                if (! $taken($number)) {
                    return $number;
                }
            }

            throw new RuntimeException('Tidak dapat membuat nomor surat unik.');
        }, 3);
    }
}
