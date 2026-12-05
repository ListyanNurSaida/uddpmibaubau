<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom waktu bisnis yang sempat dibuat sebagai TIMESTAMP NOT NULL.
     *
     * Pada MySQL/MariaDB dengan explicit_defaults_for_timestamp = OFF (mis. XAMPP),
     * kolom TIMESTAMP NOT NULL pertama di tabel otomatis mendapat
     * "ON UPDATE CURRENT_TIMESTAMP", sehingga nilainya berubah setiap baris
     * diperbarui. DATETIME tidak memiliki perilaku tersebut.
     *
     * @var array<string, list<string>>
     */
    protected array $columns = [
        'donor_screenings' => ['screened_at'],
        'donations' => ['started_at'],
        'donation_observations' => ['observed_at'],
        'blood_units' => ['collected_at'],
        'lab_tests' => ['tested_at'],
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ($this->columns as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                foreach ($columns as $column) {
                    $blueprint->dateTime($column)->change();
                }
            });
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan ke TIMESTAMP: perilaku lama berisiko mengubah data.
    }
};
