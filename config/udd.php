<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identitas UDD
    |--------------------------------------------------------------------------
    |
    | Nilai bawaan untuk identitas Unit Donor Darah. Nilai ini akan digantikan
    | oleh modul Pengaturan Profil UDD (Task 4) setelah tersedia. Jangan
    | mengisi nomor telepon atau alamat yang belum diverifikasi resmi.
    |
    */

    'name' => env('UDD_NAME', 'UDD PMI Kota Baubau'),

    'short_name' => env('UDD_SHORT_NAME', 'UDD PMI Baubau'),

    'code' => env('UDD_CODE'),

    'region' => env('UDD_REGION'),

    // Alamat situs resmi. Kunci 'website' dipakai untuk konten website publik.
    'website_url' => env('UDD_WEBSITE'),

    'address' => env('UDD_ADDRESS'),

    'city' => env('UDD_CITY', 'Kota Baubau'),

    'province' => env('UDD_PROVINCE', 'Sulawesi Tenggara'),

    'phone' => env('UDD_PHONE'),

    'emergency_phone' => env('UDD_EMERGENCY_PHONE'),

    'whatsapp' => env('UDD_WHATSAPP'),

    'email' => env('UDD_EMAIL'),

    'operating_hours' => env('UDD_OPERATING_HOURS'),

    /*
    | Path relatif terhadap folder public/, contoh: images/logo-pmi.svg
    */
    'logo_path' => env('UDD_LOGO_PATH'),

    'logo_alt_path' => env('UDD_LOGO_ALT_PATH'),

    'favicon_path' => env('UDD_FAVICON_PATH'),

    'letterhead_path' => env('UDD_LETTERHEAD_PATH'),

    'hero_image_path' => env('UDD_HERO_IMAGE_PATH'),

    'map_query' => env('UDD_MAP_QUERY', 'UDD PMI Kota Baubau'),

    'footer_description' => env('UDD_FOOTER_DESCRIPTION'),

    /*
    | Format tanggal tampilan (pola PHP translatedFormat).
    */
    'date_format' => 'j M Y',

    'social' => [
        'instagram' => env('UDD_INSTAGRAM_URL'),
        'facebook' => env('UDD_FACEBOOK_URL'),
        'tiktok' => env('UDD_TIKTOK_URL'),
        'youtube' => env('UDD_YOUTUBE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tabel (show entries)
    |--------------------------------------------------------------------------
    |
    | Nilai bawaan global. Akan dapat diubah melalui Pengaturan (Task 4/18)
    | dan di-override per pengguna. "Semua" dibatasi oleh max_rows.
    |
    */

    'table' => [
        'per_page_options' => [10, 25, 50, 100],
        'default_per_page' => 10,
        'allow_all' => true,
        'max_rows' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Data contoh landing page
    |--------------------------------------------------------------------------
    |
    | Data contoh hanya untuk meninjau tampilan di lingkungan lokal. Data ini
    | tidak pernah aktif di staging/production walaupun flag bernilai true.
    |
    */

    'landing_demo_data' => (bool) env('LANDING_DEMO_DATA', false),

    /*
    |--------------------------------------------------------------------------
    | Identitas laporan & dokumen
    |--------------------------------------------------------------------------
    */

    /*
     * Pengaturan stok darah (dapat diubah di Pengaturan → Stok Darah).
     * near_expiry_days: penanda "mendekati kedaluwarsa".
     * picking_policy: fefo (kedaluwarsa terdekat dahulu) atau fifo (produksi terlama dahulu).
     * public_enabled: tampilkan agregat stok tersedia di landing page.
     */
    'stock' => [
        'near_expiry_days' => 3,
        'picking_policy' => 'fefo',
        'public_enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Konten website publik (Pengaturan → Konten Website)
    |--------------------------------------------------------------------------
    |
    | Persyaratan donor rinci sengaja kosong: isi sesuai SOP UDD. Website tidak
    | menampilkan angka kriteria klinis yang belum ditetapkan resmi.
    |
    */
    'website' => [
        'about' => null,
        'vision' => null,
        'mission' => [],
        'services' => [
            ['title' => 'Donor darah sukarela', 'description' => 'Pelayanan donor darah di kantor UDD bagi masyarakat yang memenuhi syarat setelah pemeriksaan petugas.'],
            ['title' => 'Mobil unit donor darah', 'description' => 'Kegiatan donor darah bersama instansi, sekolah, kampus, rumah ibadah, dan komunitas.'],
            ['title' => 'Pengolahan & penyimpanan darah', 'description' => 'Darah diperiksa di laboratorium, diolah menjadi komponen, dan disimpan sesuai prosedur.'],
            ['title' => 'Pelayanan permintaan darah', 'description' => 'Penyaluran darah ke rumah sakit berdasarkan permintaan resmi yang telah diverifikasi.'],
            ['title' => 'Informasi stok darah', 'description' => 'Informasi ketersediaan darah tervalidasi per golongan yang diperbarui secara berkala.'],
        ],
        'requirements' => [],
        'preparation' => [
            'Tidur cukup pada malam sebelum donor.',
            'Makan dan minum air putih yang cukup sebelum datang.',
            'Membawa kartu identitas dan kartu donor bila ada.',
            'Menjawab pertanyaan kesehatan petugas dengan jujur.',
            'Menyampaikan kepada petugas bila sedang sakit atau minum obat.',
        ],
        // Versi teks persetujuan formulir permintaan publik; naikkan bila teks berubah.
        'request_consent_version' => '2026-11',
    ],

    /*
    |--------------------------------------------------------------------------
    | Persuratan (Pengaturan → Persuratan)
    |--------------------------------------------------------------------------
    |
    | Token: {SEQ:n} nomor urut, {KODE} kode klasifikasi jenis surat, {UDD} kode UDD,
    | {TAHUN} {TAHUN2} {BULAN} {BULAN_ROMAWI}. Jenis surat dapat memakai pola sendiri.
    | Reset: year | year_category | month | never.
    |
    */
    'letters' => [
        'outgoing_format' => '{SEQ:3}/{KODE}/{UDD}/{BULAN_ROMAWI}/{TAHUN}',
        'outgoing_reset' => 'year',
        'incoming_format' => 'IN/{TAHUN}/{SEQ:5}',
        'incoming_reset' => 'year',
        'reminder_days' => 1,
    ],

    /*
     * Logistik (Pengaturan → Logistik).
     */
    'logistics' => [
        'expiry_warning_days' => 90,
        'maintenance_warning_days' => 14,
        'emergency_approval_hours' => 24,
        // Pemeriksa penerimaan barang harus berbeda dari petugas penerima.
        'separate_inspection' => true,
    ],

    'report' => [
        'header_title' => null,
        'footer_text' => null,
        'show_logo' => true,
    ],

    /*
     * SEO & banner landing page (Task 18).
     */
    'seo' => [
        'meta_title' => null,
        'meta_description' => null,
        'meta_keywords' => 'donor darah, stok darah, UDD PMI, jadwal donor',
        'banner_enabled' => false,
        'banner_text' => null,
        'banner_url' => null,
    ],

    /*
     * Kebijakan audit & retensi data (Task 18).
     */
    'audit' => [
        'retention_days' => 365,
        'log_exports' => true,
        'log_sensitive_views' => true,
    ],

    /*
     * Kebijakan backup & retensi (Task 18 / Task 19).
     */
    'backup' => [
        'auto_enabled' => true,
        'schedule_frequency' => 'daily',
        'schedule_time' => '02:00',
        'daily_retention_days' => 7,
        'weekly_retention_weeks' => 4,
        'monthly_retention_months' => 6,
        'compress' => true,
        'include_media' => true,
        'offsite_enabled' => true,
        'offsite_label' => 'Disk Terpisah Off-Site Terenkripsi',
    ],

];
