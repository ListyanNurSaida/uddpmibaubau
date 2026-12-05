<?php

namespace App\Services\Numbering;

use Illuminate\Support\Facades\DB;

/**
 * Mengunci baris penghitung nomor (number_sequences) untuk satu kunci & periode.
 *
 * Baris yang sudah ada langsung dikunci eksklusif (SELECT … FOR UPDATE).
 * INSERT hanya dilakukan bila baris belum ada; memanggil insertOrIgnore
 * terlebih dahulu pada baris yang sudah ada memicu kunci bersama (S) yang lalu
 * dinaikkan ke kunci eksklusif (X) — pola penyebab deadlock di MySQL/MariaDB
 * ketika beberapa transaksi berjalan bersamaan.
 */
final class SequenceRow
{
    public static function lock(string $key, string $period): object
    {
        $row = DB::table('number_sequences')->where('key', $key)->where('period', $period)->lockForUpdate()->first();

        if ($row === null) {
            DB::table('number_sequences')->insertOrIgnore(['key' => $key, 'period' => $period, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('number_sequences')->where('key', $key)->where('period', $period)->lockForUpdate()->first();
        }

        return $row;
    }
}
