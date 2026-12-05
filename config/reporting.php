<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pengaturan ekspor & antrean laporan besar (Task 15, PRD 14)
    |--------------------------------------------------------------------------
    */

    'queue_threshold' => 500,

    'export_disk' => 'local',

    'export_retention_days' => 7,

    'max_range_days' => 366,

    'default_format' => 'xlsx',

    'csv_delimiter' => ';',

    'pdf_orientation' => 'portrait',

    'formats' => [
        'xlsx' => 'Excel (.xlsx)',
        'pdf' => 'PDF (.pdf)',
        'csv' => 'CSV (.csv)',
    ],

    'sensitive_modules' => [
        'donors',
        'donations',
        'blood-requests',
        'distributions',
        'employees',
        'audit',
    ],

    'modules' => [
        'employees' => ['label' => 'Data Pegawai', 'permission' => 'employees.export'],
        'donors' => ['label' => 'Data Pendonor', 'permission' => 'donors.export'],
        'donations' => ['label' => 'Pengambilan Darah', 'permission' => 'donations.export'],
        'blood-components' => ['label' => 'Stok Komponen Darah', 'permission' => 'blood-stock.export'],
        'blood-requests' => ['label' => 'Permintaan Darah', 'permission' => 'blood-requests.export'],
        'distributions' => ['label' => 'Distribusi Rumah Sakit', 'permission' => 'distribution-reports.export'],
        'incoming-letters' => ['label' => 'Register Surat Masuk', 'permission' => 'incoming-letters.export'],
        'outgoing-letters' => ['label' => 'Register Surat Keluar', 'permission' => 'outgoing-letters.export'],
        'logistic-stock' => ['label' => 'Saldo Stok Logistik', 'permission' => 'logistic-stock.export'],
        'assets' => ['label' => 'Register Aset', 'permission' => 'assets.export'],
        'targets' => ['label' => 'Target & Pencapaian', 'permission' => 'targets.export'],
        'activities' => ['label' => 'Daftar Kegiatan', 'permission' => 'activities.export'],
        'hospitals' => ['label' => 'Rumah Sakit & Faskes', 'permission' => 'hospitals.export'],
        'audit' => ['label' => 'Log Audit Sistem', 'permission' => 'audit.export'],
    ],

];
