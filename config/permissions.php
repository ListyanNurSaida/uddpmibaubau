<?php

/*
|--------------------------------------------------------------------------
| Katalog permission
|--------------------------------------------------------------------------
|
| Sumber tunggal daftar permission. Nama permission: `{resource}.{action}`.
| Setelah mengubah file ini jalankan: php artisan access:sync-permissions
| Modul baru (Task 3 dst.) menambahkan resource-nya di sini.
|
*/

return [

    'actions' => [
        'view' => 'Lihat',
        'create' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'approve' => 'Setujui',
        'reject' => 'Tolak',
        'print' => 'Cetak',
        'export' => 'Ekspor',
        'manage' => 'Kelola',
        'merge' => 'Gabungkan',
        'void' => 'Batalkan',
    ],

    /*
     * group   : pengelompokan di layar matriks hak akses
     * actions : aksi yang berlaku untuk resource tersebut
     */
    'resources' => [
        'dashboard' => [
            'label' => 'Dashboard',
            'group' => 'Umum',
            'actions' => ['view'],
        ],
        'employees' => [
            'label' => 'Data Pegawai',
            'group' => 'Kepegawaian',
            'actions' => ['view', 'create', 'update', 'delete', 'print', 'export'],
        ],
        'employee-mutations' => [
            'label' => 'Mutasi Unit/Jabatan',
            'group' => 'Kepegawaian',
            'actions' => ['view', 'create'],
        ],
        'employee-masters' => [
            'label' => 'Master Kepegawaian',
            'group' => 'Kepegawaian',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'attendance-self' => [
            'label' => 'Absen Mandiri (izin, koreksi)',
            'group' => 'Absensi',
            'actions' => ['create'],
        ],
        'attendance' => [
            'label' => 'Rekap & Dashboard Absensi',
            'group' => 'Absensi',
            'actions' => ['view', 'print', 'export'],
        ],
        'leave-requests' => [
            'label' => 'Izin/Sakit/Cuti/Dinas',
            'group' => 'Absensi',
            'actions' => ['view', 'approve', 'reject'],
        ],
        'attendance-corrections' => [
            'label' => 'Koreksi Absensi',
            'group' => 'Absensi',
            'actions' => ['view', 'approve', 'reject'],
        ],
        'attendance-settings' => [
            'label' => 'Pengaturan Absensi',
            'group' => 'Absensi',
            'actions' => ['view', 'update'],
        ],
        'donors' => [
            'label' => 'Data Pendonor',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'create', 'update', 'delete', 'merge', 'export'],
        ],
        'donor-screenings' => [
            'label' => 'Skrining/Anamnesis (data kesehatan)',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'create'],
        ],
        'donations' => [
            'label' => 'Pengambilan Darah',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'create', 'void', 'print', 'export'],
        ],
        'donation-reactions' => [
            'label' => 'Observasi & Reaksi Donor',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'create'],
        ],
        'donor-reports' => [
            'label' => 'Laporan Donor',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'print', 'export'],
        ],
        'screening-settings' => [
            'label' => 'Pengaturan Skrining (SOP)',
            'group' => 'Pendonor & Pengambilan',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'lab-results' => [
            'label' => 'Hasil Laboratorium (input & validasi)',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'create', 'approve'],
        ],
        'lab-settings' => [
            'label' => 'Parameter Uji Laboratorium (SOP)',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'blood-stock' => [
            'label' => 'Stok Darah (lihat, pindah lokasi, karantina, retur, suhu)',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'create', 'export', 'print'],
        ],
        'blood-processing' => [
            'label' => 'Pengolahan Komponen',
            'group' => 'Laboratorium & Stok',
            'actions' => ['create'],
        ],
        'blood-release' => [
            'label' => 'Rilis Produk Darah',
            'group' => 'Laboratorium & Stok',
            'actions' => ['approve'],
        ],
        'blood-distribution' => [
            'label' => 'Distribusi Produk Darah',
            'group' => 'Laboratorium & Stok',
            'actions' => ['create'],
        ],
        'blood-disposal' => [
            'label' => 'Pemusnahan Produk Darah',
            'group' => 'Laboratorium & Stok',
            'actions' => ['create'],
        ],
        'stock-adjustments' => [
            'label' => 'Penyesuaian Stok',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'create', 'approve', 'reject'],
        ],
        'stock-settings' => [
            'label' => 'Pengaturan Stok (ambang, kebijakan, publik)',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'update'],
        ],
        'stock-announcements' => [
            'label' => 'Pengumuman Kebutuhan Stok',
            'group' => 'Laboratorium & Stok',
            'actions' => ['view', 'create', 'update', 'approve', 'reject', 'archive'],
        ],
        'blood-requests' => [
            'label' => 'Permintaan Darah (input, verifikasi, persetujuan)',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['view', 'create', 'update', 'approve', 'reject', 'export', 'print'],
        ],
        'blood-dispatch' => [
            'label' => 'Alokasi & Serah Terima Darah',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['create', 'print'],
        ],
        'usage-confirmations' => [
            'label' => 'Catat Konfirmasi Pemakaian dari RS',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['create'],
        ],
        'distribution-reports' => [
            'label' => 'Laporan Distribusi',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['view', 'export'],
        ],
        'distributions' => [
            'label' => 'Pengeluaran & Jejak Pemakaian Darah',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['view', 'view-patient', 'export', 'print'],
        ],
        'hospital-portal' => [
            'label' => 'Portal Rumah Sakit (khusus akun RS)',
            'group' => 'Permintaan & Distribusi',
            'actions' => ['view', 'create'],
        ],
        'recipient-communications' => [
            'label' => 'Komunikasi Penerima (kontak & kirim pesan)',
            'group' => 'Komunikasi Penerima',
            'actions' => ['view', 'create'],
        ],
        'message-templates' => [
            'label' => 'Template Pesan WhatsApp/SMS',
            'group' => 'Komunikasi Penerima',
            'actions' => ['view', 'create', 'update', 'approve'],
        ],
        'messaging-settings' => [
            'label' => 'Gateway WhatsApp/SMS (kredensial)',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'incoming-letters' => [
            'label' => 'Surat Masuk (registrasi, arsip)',
            'group' => 'Persuratan',
            'actions' => ['view', 'create', 'update', 'export', 'print'],
        ],
        'letter-dispositions' => [
            'label' => 'Memberi Disposisi Surat',
            'group' => 'Persuratan',
            'actions' => ['create'],
        ],
        'outgoing-letters' => [
            'label' => 'Surat Keluar (draf, persetujuan, penerbitan)',
            'group' => 'Persuratan',
            'actions' => ['view', 'create', 'update', 'approve', 'export', 'print', 'void'],
        ],
        'confidential-letters' => [
            'label' => 'Surat Rahasia/Terbatas',
            'group' => 'Persuratan',
            'actions' => ['view'],
        ],
        'letter-settings' => [
            'label' => 'Pengaturan Persuratan (pola nomor)',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'logistic-masters' => [
            'label' => 'Master Logistik (barang, vendor, gudang)',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'logistic-stock' => [
            'label' => 'Saldo, Kartu Stok & Laporan Logistik',
            'group' => 'Logistik',
            'actions' => ['view', 'export'],
        ],
        'purchase-requests' => [
            'label' => 'Permintaan Pengadaan',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'approve', 'reject'],
        ],
        'purchase-orders' => [
            'label' => 'Pesanan Pembelian (PO)',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'void'],
        ],
        'goods-receipts' => [
            'label' => 'Penerimaan Barang (approve = pemeriksa)',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'approve'],
        ],
        'issue-requests' => [
            'label' => 'Permintaan Barang Unit (semua pegawai dapat mengajukan)',
            'group' => 'Logistik',
            'actions' => ['view', 'approve', 'reject'],
        ],
        'logistic-transactions' => [
            'label' => 'Pengeluaran, Transfer, Retur & Reversal',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'void'],
        ],
        'stock-writeoffs' => [
            'label' => 'Barang Rusak/Hilang/Kedaluwarsa',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'approve', 'reject'],
        ],
        'stock-opnames' => [
            'label' => 'Stock Opname',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'approve', 'reject'],
        ],
        'assets' => [
            'label' => 'Register Aset & Pemeliharaan',
            'group' => 'Logistik',
            'actions' => ['view', 'create', 'update', 'export'],
        ],
        'finance' => [
            'label' => 'Ringkasan Keuangan & Arus Kas',
            'group' => 'Keuangan',
            'actions' => ['view', 'export'],
        ],
        'finance-accounts' => [
            'label' => 'Akun Kas & Rekening Bank',
            'group' => 'Keuangan',
            'actions' => ['view', 'create', 'update'],
        ],
        'finance-tariffs' => [
            'label' => 'Tarif BPPD per Komponen Darah',
            'group' => 'Keuangan',
            'actions' => ['view', 'create', 'update'],
        ],
        'finance-transactions' => [
            'label' => 'Mutasi Kas (masuk, pengeluaran, persetujuan, reversal)',
            'group' => 'Keuangan',
            'actions' => ['view', 'create', 'approve', 'reject', 'reverse', 'export'],
        ],
        'finance-invoices' => [
            'label' => 'Tagihan BPPD Rumah Sakit & Pembayaran',
            'group' => 'Keuangan',
            'actions' => ['view', 'create', 'issue', 'pay', 'void', 'print', 'export'],
        ],
        'targets' => [
            'label' => 'Target & Pencapaian',
            'group' => 'Target & Kegiatan',
            'actions' => ['view', 'create', 'update', 'approve', 'reject', 'export', 'print'],
        ],
        'activities' => [
            'label' => 'Kegiatan & Dokumentasi',
            'group' => 'Target & Kegiatan',
            'actions' => ['view', 'create', 'update', 'approve', 'reject', 'export', 'print'],
        ],
        'publications' => [
            'label' => 'Studio Publikasi Media Sosial',
            'group' => 'Target & Kegiatan',
            'actions' => ['view', 'create', 'update', 'approve', 'reject', 'export', 'print'],
        ],
        'reports' => [
            'label' => 'Pusat Laporan & Grafik',
            'group' => 'Laporan & Sistem',
            'actions' => ['view', 'export', 'print'],
        ],
        'logistic-settings' => [
            'label' => 'Pengaturan Logistik',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'notification-settings' => [
            'label' => 'Penerima Notifikasi (role/unit/shift)',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'website-content' => [
            'label' => 'Konten Website Publik (profil, layanan, syarat donor)',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'udd-profile' => [
            'label' => 'Profil & Identitas UDD',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'system-settings' => [
            'label' => 'Pengaturan Sistem & Tabel',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'api-integrations' => [
            'label' => 'Integrasi API & Kredensial Terenkripsi',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'backup-settings' => [
            'label' => 'Kebijakan Backup & Retensi',
            'group' => 'Pengaturan',
            'actions' => ['view', 'update'],
        ],
        'backups' => [
            'label' => 'Backup Database & Pemulihan (khusus administrator)',
            'group' => 'Sistem',
            'actions' => ['view', 'create', 'download', 'restore'],
        ],
        'master-data' => [
            'label' => 'Master Data',
            'group' => 'Pengaturan',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'hospitals' => [
            'label' => 'Rumah Sakit & Faskes',
            'group' => 'Pengaturan',
            'actions' => ['view', 'create', 'update', 'delete', 'export', 'manage'],
        ],
        'signatories' => [
            'label' => 'Pejabat Penandatangan',
            'group' => 'Pengaturan',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'users' => [
            'label' => 'Akun Pengguna',
            'group' => 'Hak Akses',
            'actions' => ['view', 'create', 'update', 'manage'],
        ],
        'roles' => [
            'label' => 'Role & Permission',
            'group' => 'Hak Akses',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'access' => [
            'label' => 'Salin Hak Akses',
            'group' => 'Hak Akses',
            'actions' => ['manage'],
        ],
        'audit' => [
            'label' => 'Log Audit',
            'group' => 'Sistem',
            'actions' => ['view', 'export'],
        ],
    ],

    /*
     * Template role bawaan. Dibuat sekali oleh seeder dan dapat diubah melalui UI.
     * '*' = semua aksi pada resource tersebut.
     */
    'role_templates' => [
        'super-administrator' => [
            'name' => 'Super Administrator',
            'description' => 'Akses penuh ke seluruh sistem. Batasi pemberiannya.',
            'is_super_admin' => true,
            'permissions' => [],
        ],
        'kepala-udd' => [
            'name' => 'Kepala UDD',
            'description' => 'Melihat seluruh data, laporan, dan log audit.',
            'permissions' => [
                'dashboard' => ['view'],
                'employees' => ['view', 'print', 'export'],
                'employee-mutations' => ['view'],
                'employee-masters' => ['view'],
                'attendance-self' => ['create'],
                'attendance' => ['view', 'print', 'export'],
                'leave-requests' => ['view', 'approve', 'reject'],
                'attendance-corrections' => ['view', 'approve', 'reject'],
                'attendance-settings' => ['view'],
                'donors' => ['view', 'export'],
                'donor-screenings' => ['view'],
                'donations' => ['view', 'print', 'export'],
                'donation-reactions' => ['view'],
                'donor-reports' => ['view', 'print', 'export'],
                'screening-settings' => ['view'],
                'lab-results' => ['view'],
                'lab-settings' => ['view'],
                'blood-stock' => ['view', 'export', 'print'],
                'stock-adjustments' => ['view', 'approve', 'reject'],
                'stock-settings' => ['view'],
                'stock-announcements' => ['view', 'approve', 'reject', 'archive'],
                'blood-requests' => ['view', 'approve', 'reject', 'export', 'print'],
                'distribution-reports' => ['view', 'export'],
                'distributions' => ['view', 'export', 'print'],
                'recipient-communications' => ['view'],
                'message-templates' => ['view', 'approve'],
                'messaging-settings' => ['view'],
                'website-content' => ['view'],
                'notification-settings' => ['view'],
                'incoming-letters' => ['view', 'export', 'print'],
                'letter-dispositions' => ['create'],
                'outgoing-letters' => ['view', 'approve', 'export', 'print'],
                'confidential-letters' => ['view'],
                'letter-settings' => ['view'],
                'logistic-masters' => ['view'],
                'logistic-stock' => ['view', 'export'],
                'purchase-requests' => ['view', 'approve', 'reject'],
                'purchase-orders' => ['view'],
                'goods-receipts' => ['view', 'approve'],
                'issue-requests' => ['view', 'approve', 'reject'],
                'logistic-transactions' => ['view', 'void'],
                'stock-writeoffs' => ['view', 'approve', 'reject'],
                'stock-opnames' => ['view', 'approve', 'reject'],
                'assets' => ['view', 'export'],
                'logistic-settings' => ['view'],
                'finance' => ['view', 'export'],
                'finance-accounts' => ['view'],
                'finance-tariffs' => ['view'],
                'finance-transactions' => ['view', 'approve', 'reject', 'reverse', 'export'],
                'finance-invoices' => ['view', 'issue', 'void', 'print', 'export'],
                'targets' => ['view', 'approve', 'reject', 'export', 'print'],
                'activities' => ['view', 'approve', 'reject', 'export', 'print'],
                'publications' => ['view', 'approve', 'reject', 'export', 'print'],
                'reports' => ['view', 'export', 'print'],
                'udd-profile' => ['view'],
                'system-settings' => ['view'],
                'api-integrations' => ['view'],
                'backup-settings' => ['view'],
                'master-data' => ['view'],
                'hospitals' => ['view', 'export'],
                'signatories' => ['view'],
                'users' => ['view'],
                'roles' => ['view'],
                'audit' => ['view', 'export'],
            ],
        ],
        'admin-kepegawaian' => [
            'name' => 'Administrator Kepegawaian',
            'description' => 'Mengelola data pegawai, master, mutasi, dan akun pegawai.',
            'permissions' => [
                'dashboard' => ['view'],
                'employees' => '*',
                'employee-mutations' => '*',
                'employee-masters' => '*',
                'attendance-self' => ['create'],
                'attendance' => '*',
                'leave-requests' => '*',
                'attendance-corrections' => '*',
                'attendance-settings' => '*',
                'users' => ['view', 'create', 'update', 'manage'],
            ],
        ],
        'pelayanan-donor' => [
            'name' => 'Petugas Pelayanan Donor',
            'description' => 'Registrasi pendonor, skrining, pengambilan darah, dan observasi reaksi.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'donors' => ['view', 'create', 'update'],
                'donor-screenings' => ['view', 'create'],
                'donations' => ['view', 'create', 'print'],
                'donation-reactions' => ['view', 'create'],
                'donor-reports' => ['view'],
                'targets' => ['view'],
                'activities' => ['view', 'create', 'update'],
                'publications' => ['view', 'create', 'update', 'export', 'print'],
            ],
        ],
        'laboratorium' => [
            'name' => 'Petugas Laboratorium',
            'description' => 'Input dan validasi hasil laboratorium (validator harus berbeda dari penginput).',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'lab-results' => ['view', 'create', 'approve'],
                'blood-stock' => ['view'],
            ],
        ],
        'penyimpanan-darah' => [
            'name' => 'Petugas Pengolahan & Penyimpanan Darah',
            'description' => 'Pengolahan komponen, rilis, distribusi, retur, pemusnahan, dan pencatatan suhu.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'lab-results' => ['view'],
                'blood-stock' => ['view', 'create', 'export', 'print'],
                'blood-processing' => ['create'],
                'blood-release' => ['approve'],
                'blood-distribution' => ['create'],
                'blood-disposal' => ['create'],
                'stock-adjustments' => ['view', 'create'],
                'stock-announcements' => ['view', 'create', 'update', 'archive'],
                'blood-requests' => ['view', 'create', 'update', 'approve', 'reject', 'print'],
                'blood-dispatch' => ['create', 'print'],
                'usage-confirmations' => ['create'],
                'distribution-reports' => ['view'],
                'distributions' => ['view', 'view-patient', 'export', 'print'],
                'recipient-communications' => ['view', 'create'],
                'message-templates' => ['view', 'create', 'update'],
            ],
        ],
        'persuratan' => [
            'name' => 'Petugas Persuratan',
            'description' => 'Registrasi surat masuk, penyusunan & penerbitan surat keluar, pengiriman, dan arsip.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'incoming-letters' => '*',
                'outgoing-letters' => ['view', 'create', 'update', 'export', 'print', 'void'],
                'letter-settings' => ['view', 'update'],
            ],
        ],
        'logistik' => [
            'name' => 'Petugas Logistik & Gudang',
            'description' => 'Master barang, pengadaan, penerimaan, pengeluaran, transfer, retur, opname, dan aset. Pemeriksaan penerimaan & pengesahan dilakukan pejabat lain.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'logistic-masters' => ['view', 'create', 'update'],
                'logistic-stock' => ['view', 'export'],
                'purchase-requests' => ['view', 'create'],
                'purchase-orders' => ['view', 'create', 'void'],
                'goods-receipts' => ['view', 'create'],
                'issue-requests' => ['view'],
                'logistic-transactions' => ['view', 'create'],
                'stock-writeoffs' => ['view', 'create'],
                'stock-opnames' => ['view', 'create'],
                'assets' => ['view', 'create', 'update', 'export'],
                'logistic-settings' => ['view'],
            ],
        ],
        'keuangan' => [
            'name' => 'Petugas Keuangan',
            'description' => 'Akun kas/bank, tarif BPPD, pencatatan mutasi kas, tagihan BPPD rumah sakit, pembayaran, dan laporan keuangan.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
                'finance' => ['view', 'export'],
                'finance-accounts' => ['view', 'create', 'update'],
                'finance-tariffs' => ['view', 'create', 'update'],
                'finance-transactions' => ['view', 'create', 'export'],
                'finance-invoices' => ['view', 'create', 'issue', 'pay', 'print', 'export'],
            ],
        ],
        'portal-rumah-sakit' => [
            'name' => 'Portal Rumah Sakit',
            'description' => 'Khusus akun rumah sakit: ajukan permintaan dan konfirmasi pemakaian. Data dibatasi pada rumah sakitnya sendiri.',
            'permissions' => [
                'hospital-portal' => ['view', 'create'],
            ],
        ],
        'petugas' => [
            'name' => 'Petugas',
            'description' => 'Akses dasar pegawai. Tambahkan permission sesuai tugas.',
            'permissions' => [
                'dashboard' => ['view'],
                'attendance-self' => ['create'],
            ],
        ],
    ],

];
