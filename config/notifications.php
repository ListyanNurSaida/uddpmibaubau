<?php

/*
|--------------------------------------------------------------------------
| Notifikasi internal (in-app, Web Push, fallback)
|--------------------------------------------------------------------------
|
| permission         : penerima wajib memiliki permission ini (tidak bisa dilangkahi aturan).
| default_permission : bila belum ada aturan aktif, semua pengguna dengan permission ini
|                      menerima notifikasi in-app + push.
|
*/

return [

    'events' => [
        'blood_request.created' => [
            'label' => 'Permintaan darah baru',
            'permission' => 'blood-requests.view',
            'default_permission' => 'blood-requests.update',
        ],
        'logistics.alert' => [
            'label' => 'Ringkasan harian logistik (stok minimum, kedaluwarsa, antrean persetujuan)',
            'permission' => 'logistic-stock.view',
            'default_permission' => 'logistic-masters.update',
        ],
    ],

    'channels' => [
        'push' => 'Web Push (perangkat yang diizinkan)',
        'email' => 'Email (bila server email dikonfigurasi)',
        'whatsapp' => 'WhatsApp (bila gateway aktif)',
        'sms' => 'SMS (bila gateway aktif)',
    ],

    // Kanal cadangan (email/WhatsApp/SMS) hanya untuk urgensi ini agar tidak berisik.
    'fallback_urgencies' => ['urgent', 'emergency'],

];
