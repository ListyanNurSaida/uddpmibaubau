<?php

/*
|--------------------------------------------------------------------------
| Katalog master data
|--------------------------------------------------------------------------
|
| Setiap tipe disimpan di tabel reference_items. "fields" adalah atribut
| tambahan khusus tipe tersebut (disimpan di kolom attributes).
| Jenis field: text, number, select (dengan "options").
|
| Parameter klinis (masa simpan, suhu) WAJIB diisi sesuai SOP resmi UDD;
| sistem tidak menyediakan nilai bawaan untuk parameter tersebut.
|
*/

return [

    'blood-groups' => [
        'label' => 'Golongan Darah',
        'group' => 'Darah',
        'fields' => [],
        'seed' => [
            ['code' => 'A', 'name' => 'A'],
            ['code' => 'B', 'name' => 'B'],
            ['code' => 'AB', 'name' => 'AB'],
            ['code' => 'O', 'name' => 'O'],
        ],
    ],

    'rhesus' => [
        'label' => 'Rhesus',
        'group' => 'Darah',
        'fields' => [],
        'seed' => [
            ['code' => 'POS', 'name' => 'Positif (+)'],
            ['code' => 'NEG', 'name' => 'Negatif (−)'],
        ],
    ],

    'blood-components' => [
        'label' => 'Komponen Darah',
        'group' => 'Darah',
        'fields' => [
            'shelf_life_days' => ['label' => 'Masa simpan (hari)', 'type' => 'number', 'min' => 0, 'max' => 3650, 'hint' => 'Sesuai SOP'],
            'storage_temp_min' => ['label' => 'Suhu simpan min (°C)', 'type' => 'number', 'min' => -90, 'max' => 40, 'not_above' => 'storage_temp_max'],
            'storage_temp_max' => ['label' => 'Suhu simpan maks (°C)', 'type' => 'number', 'min' => -90, 'max' => 40],
            'show_public' => ['label' => 'Tampil di stok publik', 'type' => 'select', 'options' => ['yes' => 'Ya', 'no' => 'Tidak']],
            'crossmatch_required' => ['label' => 'Wajib uji kompatibilitas', 'type' => 'select', 'options' => ['yes' => 'Ya', 'no' => 'Tidak'], 'hint' => 'Sesuai SOP; kosong = wajib'],
        ],
    ],

    'bag-types' => [
        'label' => 'Jenis Kantong',
        'group' => 'Darah',
        'fields' => [
            'volume_ml' => ['label' => 'Volume (ml)', 'type' => 'number', 'min' => 0, 'max' => 2000],
            'configuration' => ['label' => 'Konfigurasi', 'type' => 'select', 'manageable_options' => true, 'options' => ['single' => 'Single', 'double' => 'Double', 'triple' => 'Triple', 'quadruple' => 'Quadruple', 'pediatric' => 'Pediatrik', 'apheresis' => 'Apheresis', 'other' => 'Lainnya']],
        ],
    ],

    'donor-reactions' => [
        'label' => 'Jenis Reaksi Donor',
        'group' => 'Donor',
        'fields' => [],
        'seed' => [
            ['code' => 'DIZZY', 'name' => 'Pusing'],
            ['code' => 'NAUSEA', 'name' => 'Mual/muntah'],
            ['code' => 'SYNCOPE', 'name' => 'Sinkop (pingsan)'],
            ['code' => 'HEMATOMA', 'name' => 'Hematoma'],
            ['code' => 'OTHER', 'name' => 'Lainnya'],
        ],
    ],

    'deferral-reasons' => [
        'label' => 'Alasan Penangguhan',
        'group' => 'Donor',
        'fields' => [
            'sop_reference' => ['label' => 'Rujukan SOP', 'type' => 'text', 'max' => 150],
        ],
    ],

    'storage-locations' => [
        'label' => 'Lokasi Penyimpanan',
        'group' => 'Darah',
        'fields' => [
            'equipment' => ['label' => 'Jenis alat', 'type' => 'select', 'manageable_options' => true, 'options' => ['blood_bank_refrigerator' => 'Blood bank refrigerator', 'plasma_freezer' => 'Plasma freezer', 'platelet_agitator' => 'Platelet agitator/incubator', 'quarantine' => 'Area karantina', 'other' => 'Lainnya']],
            'temp_min' => ['label' => 'Suhu min (°C)', 'type' => 'number', 'min' => -90, 'max' => 40, 'not_above' => 'temp_max'],
            'temp_max' => ['label' => 'Suhu maks (°C)', 'type' => 'number', 'min' => -90, 'max' => 40],
            'capacity' => ['label' => 'Kapasitas (kantong)', 'type' => 'number', 'min' => 0, 'max' => 100000],
            'room' => ['label' => 'Ruangan', 'type' => 'text'],
        ],
    ],

    'letter-categories' => [
        'label' => 'Kategori Surat',
        'group' => 'Administrasi',
        'fields' => [
            'classification_code' => ['label' => 'Kode klasifikasi', 'type' => 'text', 'hint' => 'Sesuai pedoman tata naskah; kosong = kode jenis'],
            'number_format' => ['label' => 'Pola nomor khusus', 'type' => 'text', 'hint' => 'Kosong = pola umum. Wajib memuat {SEQ:n}'],
            'restricted' => ['label' => 'Akses terbatas', 'type' => 'select', 'options' => ['no' => 'Tidak', 'yes' => 'Ya (mis. kepegawaian)']],
        ],
    ],

    'logistic-categories' => [
        'label' => 'Kategori Logistik',
        'group' => 'Logistik',
        'fields' => [],
    ],

    'logistic-units' => [
        'label' => 'Satuan Barang',
        'group' => 'Logistik',
        'fields' => [],
    ],

    'activity-categories' => [
        'label' => 'Kategori Kegiatan',
        'group' => 'Administrasi',
        'fields' => [],
    ],

    'notification-categories' => [
        'label' => 'Kategori Notifikasi',
        'group' => 'Administrasi',
        'fields' => [
            'priority' => ['label' => 'Prioritas', 'type' => 'select', 'options' => ['low' => 'Rendah', 'normal' => 'Normal', 'high' => 'Tinggi', 'urgent' => 'Darurat']],
        ],
    ],

];
