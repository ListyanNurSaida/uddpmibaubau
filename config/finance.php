<?php

return [

    'numbering' => [
        'transaction' => 'FIN-{YYYY}-{SEQ:5}',
        'invoice' => 'INV-{YYYY}-{SEQ:4}',
        'payment' => 'PAY-{YYYY}-{SEQ:4}',
    ],

    'account_types' => [
        'cash' => 'Kas Tunai',
        'bank' => 'Rekening Bank',
    ],

    'transaction_types' => [
        'income' => 'Pemasukan',
        'expense' => 'Pengeluaran',
    ],

    'transaction_categories' => [
        'bppd' => 'Penggantian BPPD',
        'grant' => 'Hibah / Bantuan / CSR',
        'procurement' => 'Pengadaan Logistik',
        'operational' => 'Operasional UDD',
        'salary' => 'Kesejahteraan / Honor',
        'other' => 'Lainnya',
    ],

    'transaction_statuses' => [
        'pending_approval' => 'Menunggu Persetujuan',
        'posted' => 'Terposting',
        'rejected' => 'Ditolak',
        'reversed' => 'Dibatalkan (Reversal)',
    ],

    'invoice_statuses' => [
        'draft' => 'Draf',
        'issued' => 'Diterbitkan',
        'partially_paid' => 'Dibayar Sebagian',
        'paid' => 'Lunas',
        'void' => 'Dibatalkan',
    ],

    'payment_methods' => [
        'transfer' => 'Transfer Bank',
        'cash' => 'Tunai',
        'giro' => 'Bilyet Giro / Cek',
    ],

];
