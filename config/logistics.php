<?php

/*
|--------------------------------------------------------------------------
| Logistik & inventaris (PRD 10)
|--------------------------------------------------------------------------
|
| Pengaturan yang dapat diubah dari aplikasi (Pengaturan → Logistik) ada di
| config('udd.logistics'). File ini berisi definisi tipe dokumen dan label.
|
*/

return [

    'numbering' => [
        'purchase_request' => env('LOGISTIC_PR_NUMBER_FORMAT', 'PP{YY}{MM}{SEQ:4}'),
        'purchase_order' => env('LOGISTIC_PO_NUMBER_FORMAT', 'PO{YY}{MM}{SEQ:4}'),
        'goods_receipt' => env('LOGISTIC_GR_NUMBER_FORMAT', 'TB{YY}{MM}{SEQ:4}'),
        'issue_request' => env('LOGISTIC_ISSUE_NUMBER_FORMAT', 'BK{YY}{MM}{SEQ:4}'),
        'transfer' => env('LOGISTIC_TRANSFER_NUMBER_FORMAT', 'MT{YY}{MM}{SEQ:4}'),
        'vendor_return' => env('LOGISTIC_VENDOR_RETURN_NUMBER_FORMAT', 'RV{YY}{MM}{SEQ:4}'),
        'unit_return' => env('LOGISTIC_UNIT_RETURN_NUMBER_FORMAT', 'RU{YY}{MM}{SEQ:4}'),
        'writeoff' => env('LOGISTIC_WRITEOFF_NUMBER_FORMAT', 'BR{YY}{MM}{SEQ:4}'),
        'opname' => env('LOGISTIC_OPNAME_NUMBER_FORMAT', 'SO{YY}{MM}{SEQ:3}'),
        'asset' => env('ASSET_NUMBER_FORMAT', 'AST{YY}{SEQ:5}'),
    ],

    /*
     * view     : permission untuk melihat semua dokumen tipe ini
     *            (pemohon/pembuat selalu dapat melihat dokumennya sendiri)
     * create   : permission membuat; null = semua pegawai internal
     * stock    : in (menambah), out (mengurangi), move (transfer), adjust (opname), null
     */
    'types' => [
        'purchase_request' => ['label' => 'Permintaan Pengadaan', 'short' => 'Pengadaan', 'view' => 'purchase-requests.view', 'create' => 'purchase-requests.create', 'stock' => null],
        'purchase_order' => ['label' => 'Pesanan Pembelian (PO)', 'short' => 'PO', 'view' => 'purchase-orders.view', 'create' => 'purchase-orders.create', 'stock' => null],
        'goods_receipt' => ['label' => 'Penerimaan Barang', 'short' => 'Penerimaan', 'view' => 'goods-receipts.view', 'create' => 'goods-receipts.create', 'stock' => 'in'],
        'issue_request' => ['label' => 'Permintaan & Pengeluaran Barang', 'short' => 'Pengeluaran', 'view' => 'issue-requests.view', 'create' => null, 'stock' => 'out'],
        'transfer' => ['label' => 'Transfer Antar-Gudang', 'short' => 'Transfer', 'view' => 'logistic-transactions.view', 'create' => 'logistic-transactions.create', 'stock' => 'move'],
        'vendor_return' => ['label' => 'Retur ke Vendor', 'short' => 'Retur vendor', 'view' => 'logistic-transactions.view', 'create' => 'logistic-transactions.create', 'stock' => 'out'],
        'unit_return' => ['label' => 'Retur dari Unit', 'short' => 'Retur unit', 'view' => 'logistic-transactions.view', 'create' => 'logistic-transactions.create', 'stock' => 'in'],
        'writeoff' => ['label' => 'Barang Rusak/Hilang/Kedaluwarsa', 'short' => 'Rusak/hilang', 'view' => 'stock-writeoffs.view', 'create' => 'stock-writeoffs.create', 'stock' => 'out'],
        'opname' => ['label' => 'Stock Opname', 'short' => 'Opname', 'view' => 'stock-opnames.view', 'create' => 'stock-opnames.create', 'stock' => 'adjust'],
    ],

    'statuses' => [
        'draft' => 'Draf',
        'submitted' => 'Diajukan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'ordered' => 'Sudah dipesan',
        'issued' => 'Dikeluarkan',
        'partial' => 'Diterima sebagian',
        'completed' => 'Selesai',
        'inspection' => 'Menunggu pemeriksaan',
        'counting' => 'Sedang dihitung',
        'posted' => 'Diposting',
        'received' => 'Diterima unit',
        'cancelled' => 'Dibatalkan',
        'reversed' => 'Dibatalkan (reversal)',
    ],

    'status_tones' => [
        'draft' => 'neutral', 'submitted' => 'info', 'approved' => 'info', 'rejected' => 'danger', 'ordered' => 'info',
        'issued' => 'warning', 'partial' => 'warning', 'completed' => 'success', 'inspection' => 'warning', 'counting' => 'warning',
        'posted' => 'success', 'received' => 'success', 'cancelled' => 'neutral', 'reversed' => 'neutral',
    ],

    'receipt_results' => [
        'full' => 'Diterima penuh',
        'partial' => 'Diterima sebagian',
        'rejected' => 'Ditolak seluruhnya',
    ],

    'writeoff_reasons' => [
        'damaged' => 'Rusak',
        'lost' => 'Hilang',
        'expired' => 'Kedaluwarsa',
    ],

    'conditions' => [
        'good' => 'Baik',
        'damaged' => 'Rusak',
    ],

    'movement_types' => [
        'goods_receipt' => 'Penerimaan',
        'issue_request' => 'Pengeluaran',
        'transfer_out' => 'Transfer keluar',
        'transfer_in' => 'Transfer masuk',
        'vendor_return' => 'Retur ke vendor',
        'unit_return' => 'Retur dari unit',
        'writeoff' => 'Rusak/hilang/kedaluwarsa',
        'opname' => 'Penyesuaian opname',
        'reversal' => 'Reversal',
    ],

    'file_kinds' => [
        'delivery_note' => 'Surat jalan',
        'invoice' => 'Faktur',
        'evidence' => 'Bukti/foto',
        'handover' => 'Berita acara/serah terima',
        'other' => 'Lainnya',
    ],

    'asset_statuses' => [
        'available' => 'Tersedia',
        'in_use' => 'Digunakan',
        'loaned' => 'Dipinjam',
        'maintenance' => 'Dalam perbaikan',
        'disposed' => 'Dihapuskan',
    ],

    'asset_conditions' => [
        'good' => 'Baik',
        'minor_damage' => 'Rusak ringan',
        'major_damage' => 'Rusak berat',
    ],

    'asset_events' => [
        'registered' => 'Didaftarkan',
        'maintenance' => 'Pemeliharaan',
        'repair' => 'Perbaikan/servis',
        'calibration' => 'Kalibrasi',
        'loan' => 'Dipinjamkan',
        'return' => 'Dikembalikan',
        'assignment' => 'Penempatan/pemakai',
        'condition' => 'Perubahan kondisi',
        'disposal' => 'Penghapusan',
    ],

    /*
     * Isi awal kategori & satuan (Pengaturan → Logistik → Muat isian bawaan).
     * Tidak ditandai data sistem sehingga bebas diubah di Master Data.
     */
    'default_masters' => [
        'logistic-categories' => [
            'ALKES' => 'Alat kesehatan', 'BMHP' => 'Bahan medis habis pakai', 'REAGEN' => 'Reagen', 'KANTONG' => 'Kantong darah', 'APD' => 'APD',
            'ATK' => 'ATK', 'KANTOR' => 'Perlengkapan kantor', 'KEBERSIHAN' => 'Bahan kebersihan', 'SUKUCADANG' => 'Suku cadang', 'LAIN' => 'Lainnya',
        ],
        'logistic-units' => [
            'PCS' => 'Pcs', 'BOX' => 'Box', 'PAK' => 'Pak', 'BTL' => 'Botol', 'KIT' => 'Kit', 'SET' => 'Set', 'UNIT' => 'Unit',
            'RIM' => 'Rim', 'LBR' => 'Lembar', 'ROL' => 'Roll', 'PSG' => 'Pasang', 'L' => 'Liter', 'ML' => 'Mililiter', 'KG' => 'Kilogram',
        ],
    ],

];
