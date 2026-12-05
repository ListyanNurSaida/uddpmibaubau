<?php

namespace App\Services\Numbering;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Generator nomor berurutan yang aman dari duplikasi.
 *
 * Penghitung disimpan per kunci dan periode di tabel number_sequences dan
 * dinaikkan di dalam transaksi dengan penguncian baris, sehingga dua
 * permintaan bersamaan tidak memperoleh nomor yang sama. Keunikan akhir
 * tetap dijaga oleh unique index pada tabel tujuan.
 */
class NumberGenerator
{
    protected const MAX_ATTEMPTS = 20;

    /**
     * @param  string  $key  kunci format di config('donor.numbering'), atau path config lengkap (mis. logistics.numbering.goods_receipt)
     * @param  (Closure(string): bool)|null  $taken  pemeriksa nomor yang sudah dipakai (mis. setelah format diubah)
     */
    public function next(string $key, ?Carbon $at = null, ?Closure $taken = null): string
    {
        $format = self::formatFor($key);

        if ($format === '' || ! preg_match('/\{SEQ:(\d{1,2})\}/', $format)) {
            throw new InvalidArgumentException("Format penomoran [{$key}] wajib memuat token {SEQ:n}.");
        }

        $at ??= Carbon::now();

        return DB::transaction(function () use ($key, $format, $at, $taken): string {
            $period = $this->period($format, $at);

            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                $row = SequenceRow::lock($key, $period);
                $value = (int) $row->last_value + 1;

                DB::table('number_sequences')->where('id', $row->id)->update(['last_value' => $value, 'updated_at' => now()]);

                $number = $this->format($format, $at, $value);

                if ($taken === null || ! $taken($number)) {
                    return $number;
                }
            }

            throw new RuntimeException("Tidak dapat membuat nomor unik untuk [{$key}].");
        }, 3);
    }

    /**
     * Pratinjau nomor berikutnya tanpa menaikkan penghitung.
     */
    public function preview(string $key, ?Carbon $at = null): string
    {
        $format = self::formatFor($key);
        $at ??= Carbon::now();
        $last = (int) DB::table('number_sequences')->where('key', $key)->where('period', $this->period($format, $at))->value('last_value');

        return $this->format($format, $at, $last + 1);
    }

    public static function formatFor(string $key): string
    {
        return (string) (str_contains($key, '.') ? config($key) : config("donor.numbering.{$key}"));
    }

    public function format(string $format, Carbon $at, int $value): string
    {
        $result = strtr($format, [
            '{YYYY}' => $at->format('Y'),
            '{YY}' => $at->format('y'),
            '{MM}' => $at->format('m'),
            '{DD}' => $at->format('d'),
        ]);

        return (string) preg_replace_callback('/\{SEQ:(\d{1,2})\}/', fn (array $match) => str_pad((string) $value, (int) $match[1], '0', STR_PAD_LEFT), $result);
    }

    protected function period(string $format, Carbon $at): string
    {
        return match (true) {
            str_contains($format, '{DD}') => $at->format('Ymd'),
            str_contains($format, '{MM}') => $at->format('Ym'),
            str_contains($format, '{YY}'), str_contains($format, '{YYYY}') => $at->format('Y'),
            default => 'all',
        };
    }
}
