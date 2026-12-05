<?php

/*
|--------------------------------------------------------------------------
| Persuratan — label & daftar pilihan (PRD 9)
|--------------------------------------------------------------------------
*/

return [

    'incoming_statuses' => [
        'registered' => 'Diregistrasi',
        'awaiting_disposition' => 'Menunggu disposisi',
        'disposed' => 'Didisposisikan',
        'in_progress' => 'Dalam proses',
        'completed' => 'Selesai',
        'archived' => 'Arsip',
    ],

    'outgoing_statuses' => [
        'draft' => 'Draf',
        'in_review' => 'Menunggu persetujuan',
        'issued' => 'Terbit',
        'sent' => 'Terkirim',
        'archived' => 'Arsip',
        'cancelled' => 'Dibatalkan',
    ],

    'disposition_statuses' => [
        'pending' => 'Belum dibaca/dikerjakan',
        'in_progress' => 'Dalam proses',
        'done' => 'Selesai',
    ],

    'urgencies' => [
        'normal' => 'Biasa',
        'urgent' => 'Segera',
        'very_urgent' => 'Sangat segera',
    ],

    'confidentiality' => [
        'normal' => 'Biasa',
        'limited' => 'Terbatas',
        'secret' => 'Rahasia',
    ],

    'channels' => [
        'physical' => 'Fisik/kurir',
        'email' => 'Email',
        'other' => 'Kanal resmi lain',
    ],

    'send_methods' => [
        'courier' => 'Diantar kurir/ekspedisi',
        'hand' => 'Diserahkan langsung',
        'email' => 'Email',
        'post' => 'Pos',
        'other' => 'Lainnya',
    ],

    'reset_options' => [
        'year' => 'Per tahun',
        'year_category' => 'Per tahun dan per jenis/klasifikasi',
        'month' => 'Per bulan',
        'never' => 'Tidak pernah direset',
    ],

    /*
     * Daftar keperluan bawaan (PRD 9.4) yang dapat dimuat admin dari halaman
     * Pengaturan Persuratan. Kode klasifikasi wajib disesuaikan dengan pedoman resmi.
     */
    'default_categories' => [
        ['code' => 'UND', 'name' => 'Undangan'],
        ['code' => 'PMH', 'name' => 'Permohonan'],
        ['code' => 'PBT', 'name' => 'Pemberitahuan'],
        ['code' => 'ST', 'name' => 'Tugas/perintah tugas'],
        ['code' => 'KET', 'name' => 'Keterangan'],
        ['code' => 'REK', 'name' => 'Rekomendasi'],
        ['code' => 'PGT', 'name' => 'Pengantar'],
        ['code' => 'BLS', 'name' => 'Balasan/konfirmasi'],
        ['code' => 'MOU', 'name' => 'Kerja sama/MoU'],
        ['code' => 'PDT', 'name' => 'Permintaan data'],
        ['code' => 'LAP', 'name' => 'Laporan'],
        ['code' => 'SK', 'name' => 'Keputusan/penetapan internal'],
        ['code' => 'BAST', 'name' => 'Serah terima'],
        ['code' => 'KPG', 'name' => 'Teguran/administrasi kepegawaian', 'restricted' => true],
        ['code' => 'LL', 'name' => 'Lainnya'],
    ],

];
