<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pengaturan eksekusi Backup & Pemulihan (Task 19, PRD 17)
    |--------------------------------------------------------------------------
    */

    'system_prefix' => 'udd-pmi-baubau',

    'disk' => env('BACKUP_DISK', 'local'),

    'offsite_disk' => env('BACKUP_OFFSITE_DISK', 'backups_offsite'),

    'encrypt_primary' => (bool) env('BACKUP_ENCRYPT_PRIMARY', false),

    'encrypt_offsite' => (bool) env('BACKUP_ENCRYPT_OFFSITE', true),

    'mysqldump_binary' => env('MYSQLDUMP_BINARY', 'mysqldump'),

    'mysql_binary' => env('MYSQL_BINARY', 'mysql'),

    /*
     * Restore produksi lewat UI web secara bawaan diblokir kecuali flag diaktifkan
     * selama jendela pemeliharaan terencana DAN melewati konfirmasi berlapis.
     */
    'allow_web_production_restore' => (bool) env('BACKUP_ALLOW_WEB_PRODUCTION_RESTORE', false),

    'statuses' => [
        'running' => 'Berjalan',
        'completed' => 'Berhasil',
        'failed' => 'Gagal',
        'pruned' => 'Dihapus Retensi',
    ],

    'tiers' => [
        'manual' => 'Manual',
        'daily' => 'Harian',
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
    ],

];
