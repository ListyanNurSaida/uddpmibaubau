<?php

/*
|--------------------------------------------------------------------------
| Laboratorium & stok darah
|--------------------------------------------------------------------------
|
| Hanya daftar status/transaksi. Parameter uji laboratorium, masa simpan,
| suhu, dan ambang stok minimum diisi admin sesuai SOP melalui aplikasi.
|
*/

return [

    'component_statuses' => [
        'quarantine' => 'Karantina',
        'released' => 'Tersedia (rilis)',
        'reserved' => 'Dialokasikan untuk permintaan',
        'unfit' => 'Tidak layak',
        'expired' => 'Kedaluwarsa',
        'distributed' => 'Didistribusikan',
        'discarded' => 'Dimusnahkan',
        'written_off' => 'Dihapusbukukan',
    ],

    /*
     * Status yang secara fisik masih berada di UDD (dihitung dalam stok fisik).
     */
    'in_stock_statuses' => ['quarantine', 'released', 'reserved', 'unfit', 'expired'],

    'movement_types' => [
        'receive' => 'Penerimaan hasil produksi',
        'transfer' => 'Pindah lokasi',
        'quarantine' => 'Karantina',
        'release' => 'Rilis',
        'reserve' => 'Alokasi untuk permintaan',
        'unreserve' => 'Batal alokasi',
        'unfit' => 'Dinyatakan tidak layak',
        'expire' => 'Kedaluwarsa',
        'distribute' => 'Distribusi',
        'return' => 'Retur',
        'discard' => 'Pemusnahan',
        'adjust' => 'Penyesuaian',
    ],

    'lab_result_types' => [
        'select' => 'Pilihan (mis. reaktif / non-reaktif)',
        'number' => 'Angka',
        'text' => 'Teks (informasi)',
    ],

    'lab_statuses' => [
        'submitted' => 'Menunggu validasi',
        'validated' => 'Tervalidasi',
        'rejected' => 'Dikembalikan',
    ],

    'lab_outcomes' => [
        'pass' => 'Memenuhi syarat',
        'fail' => 'Tidak memenuhi syarat',
    ],

    'abo' => ['A', 'B', 'AB', 'O'],

    /*
    |----------------------------------------------------------------------
    | Permintaan & distribusi (Task 7)
    |----------------------------------------------------------------------
    */
    'request_sources' => [
        'portal' => 'Portal rumah sakit',
        'internal' => 'Diinput petugas UDD',
        'public' => 'Formulir publik',
    ],

    'request_statuses' => [
        'pending_verification' => 'Menunggu verifikasi',
        'submitted' => 'Diajukan',
        'verified' => 'Terverifikasi',
        'approved' => 'Disetujui (penyiapan)',
        'partially_fulfilled' => 'Terpenuhi sebagian',
        'fulfilled' => 'Terpenuhi',
        'closed' => 'Ditutup (sebagian)',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ],

    'open_request_statuses' => ['pending_verification', 'submitted', 'verified', 'approved', 'partially_fulfilled'],

    'urgencies' => [
        'routine' => 'Biasa (terjadwal)',
        'urgent' => 'Segera',
        'emergency' => 'Darurat (cito)',
    ],

    'priorities' => [
        'normal' => 'Normal',
        'high' => 'Tinggi',
        'critical' => 'Kritis',
    ],

    /*
     * Hasil uji kompatibilitas per kantong dicatat petugas sesuai SOP.
     * Sistem tidak menentukan kompatibilitas ABO secara otomatis.
     */
    'compatibility_results' => [
        'compatible' => 'Kompatibel',
        'incompatible' => 'Tidak kompatibel',
        'not_required' => 'Tidak dipersyaratkan SOP untuk komponen ini',
    ],

    'allocation_statuses' => [
        'reserved' => 'Dialokasikan',
        'dispatched' => 'Dikirim',
        'cancelled' => 'Dibatalkan',
    ],

    /*
     * Status di rumah sakit — hanya dari konfirmasi rumah sakit (PRD 7.5).
     * "Dikirim" tidak pernah berarti "digunakan".
     */
    'hospital_statuses' => [
        'dispatched' => 'Dikirim, belum dikonfirmasi RS',
        'received' => 'Diterima RS',
        'used' => 'Digunakan/ditransfusikan',
        'returned' => 'Dikembalikan ke UDD',
        'discarded' => 'Dimusnahkan di RS',
    ],

    'hospital_transitions' => [
        'dispatched' => ['received', 'returned', 'discarded'],
        'received' => ['used', 'returned', 'discarded'],
    ],

    'rh' => ['POS' => '+', 'NEG' => '−'],

    /*
     * Pengaturan pengumuman kebutuhan stok profesional (Task 17, PRD 8.5).
     */
    'announcements' => [
        'numbering' => 'PKS-{YYYY}-{SEQ:4}',
        'statuses' => [
            'draft' => 'Draf',
            'pending_approval' => 'Menunggu Persetujuan',
            'approved' => 'Disetujui / Tayang',
            'needs_review' => 'Perlu Tinjau (Terpenuhi)',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
            'archived' => 'Diarsipkan',
        ],
        'title_presets' => [
            'Informasi Ketersediaan dan Kebutuhan Stok Darah',
            'Jadwal Donor dan Kebutuhan Golongan Darah',
            'Pembaruan Ketersediaan Darah',
        ],
        'default_voluntary_call' => 'Partisipasi Anda bersifat sukarela sesuai persyaratan kesehatan pendonor. Mari berdonor darah secara berkala di UDD PMI atau lokasi Mobil Unit terdekat.',
        'blocked_coercive_terms' => [
            'mengemis',
            'belas kasihan',
            'tolong sekali',
            'mohon dengan sangat',
            'kalau tidak donor',
            'wajib donor',
            'harus donor sekarang',
        ],
    ],

];
