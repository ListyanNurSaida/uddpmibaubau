<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pengaturan periode & penomoran Target / Kegiatan
    |--------------------------------------------------------------------------
    */

    // Hari awal minggu sesuai standar ISO/Carbon: 1 = Senin, 0 = Minggu, 6 = Sabtu.
    'week_starts_on' => 1,

    'week_days' => [
        1 => 'Senin',
        0 => 'Minggu',
        6 => 'Sabtu',
    ],

    'period_types' => [
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
    ],

    'period_statuses' => [
        'open' => 'Aktif',
        'closed' => 'Ditutup',
    ],

    'target_statuses' => [
        'draft' => 'Draf',
        'pending_approval' => 'Menunggu Persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ],

    'comparison_modes' => [
        'at_least' => 'Minimal mencapai target (≥)',
        'at_most' => 'Maksimal tidak melebihi target (≤)',
    ],

    'numbering' => [
        'activity' => 'KEG-{YYYY}-{SEQ:4}',
    ],

    /*
    |--------------------------------------------------------------------------
    | Katalog metrik / indikator target & definisi rumus baku
    |--------------------------------------------------------------------------
    |
    | Setiap metrik memiliki rumus tegas agar angka realisasi tidak dihitung
    | ganda dan selaras dengan modul Donor, Permintaan, Distribusi, & Kegiatan.
    |
    */

    'metrics' => [
        'donor_total' => [
            'label' => 'Jumlah Pendonor Total (Unik)',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'pendonor',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(DISTINCT donor_id) pada tabel donations dengan status = "completed" dan started_at di dalam rentang periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'donor_voluntary' => [
            'label' => 'Donasi Sukarela',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'donasi',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(donations.id) dengan status = "completed", category = "voluntary", dan started_at di dalam periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'donor_replacement' => [
            'label' => 'Donasi Pengganti',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'donasi',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(donations.id) dengan status = "completed", category = "replacement", dan started_at di dalam periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'donation_completed' => [
            'label' => 'Jumlah Donasi Berhasil',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'donasi',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(donations.id) dengan status = "completed" (tidak menghitung pengambilan tidak tuntas atau dibatalkan/voided) pada periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'donor_blood_group' => [
            'label' => 'Donasi Berhasil per Golongan Darah',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'donasi',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(donations.id) berstatus "completed" pada periode, difilter menurut golongan darah (dan rhesus bila dipilih) pada profil pendonor.',
            'scopes' => ['blood_group', 'rhesus'],
            'is_manual' => false,
        ],
        'donor_location' => [
            'label' => 'Donasi Berhasil per Lokasi / Unit',
            'group' => 'donor',
            'group_label' => 'Donor',
            'unit' => 'donasi',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(donations.id) berstatus "completed" pada periode, difilter menurut nama lokasi pengambilan (Kantor UDD / Mobil Unit).',
            'scopes' => ['location'],
            'is_manual' => false,
        ],
        'distribution_units' => [
            'label' => 'Unit / Komponen Darah Disalurkan',
            'group' => 'distribution',
            'group_label' => 'Distribusi & Pelayanan',
            'unit' => 'kantong',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(blood_request_allocations.id) berstatus "dispatched" dengan waktu serah terima (dispatched_at) di dalam periode; retur/pembatalan tidak dihitung.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'distribution_hospitals' => [
            'label' => 'Jumlah Rumah Sakit Dilayani',
            'group' => 'distribution',
            'group_label' => 'Distribusi & Pelayanan',
            'unit' => 'rumah sakit',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(DISTINCT hospital_id) pada serah terima (blood_dispatches) dengan dispatched_at di dalam periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'request_response_minutes' => [
            'label' => 'Rata-rata Waktu Respons Permintaan',
            'group' => 'distribution',
            'group_label' => 'Distribusi & Pelayanan',
            'unit' => 'menit',
            'comparison_mode' => 'at_most',
            'formula' => 'Rata-rata selisih menit dari created_at hingga verified_at untuk permintaan darah yang diverifikasi di dalam periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'request_fulfillment_rate' => [
            'label' => 'Tingkat Pemenuhan Permintaan',
            'group' => 'distribution',
            'group_label' => 'Distribusi & Pelayanan',
            'unit' => '%',
            'comparison_mode' => 'at_least',
            'formula' => '(SUM(dispatched_quantity) / SUM(quantity)) × 100 pada permintaan disetujui/diproses (approved, partially_fulfilled, fulfilled, closed) yang dibuat di periode.',
            'scopes' => [],
            'is_manual' => false,
        ],
        'activity_count' => [
            'label' => 'Jumlah Kegiatan Terlaksana / Terbit',
            'group' => 'activity',
            'group_label' => 'Kegiatan',
            'unit' => 'kegiatan',
            'comparison_mode' => 'at_least',
            'formula' => 'COUNT(activities.id) berstatus "published" atau "archived" dengan waktu mulai (starts_at) di dalam periode (opsional per kategori kegiatan).',
            'scopes' => ['category'],
            'is_manual' => false,
        ],
        'quality_indicator' => [
            'label' => 'Indikator Mutu Pimpinan (Manual)',
            'group' => 'quality',
            'group_label' => 'Indikator Mutu',
            'unit' => 'poin',
            'comparison_mode' => 'at_least',
            'formula' => 'Capaian diisi secara manual oleh petugas berwenang sesuai bukti indikator mutu yang disetujui pimpinan UDD.',
            'scopes' => ['work_unit'],
            'is_manual' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Jenis & status kegiatan serta media
    |--------------------------------------------------------------------------
    */

    'activity_types' => [
        'donor_drive' => 'Donor Darah / Mobil Unit',
        'education' => 'Edukasi',
        'socialization' => 'Sosialisasi',
        'cooperation' => 'Kerja Sama',
        'other' => 'Lainnya',
    ],

    'activity_statuses' => [
        'draft' => 'Draf',
        'in_review' => 'Menunggu Persetujuan',
        'published' => 'Terbit',
        'archived' => 'Arsip',
    ],

    'media' => [
        'disk' => 'local',
        'max_kb' => 4096,
        'mimes' => 'jpg,jpeg,png,webp',
    ],

];
