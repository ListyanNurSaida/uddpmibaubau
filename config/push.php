<?php

/*
|--------------------------------------------------------------------------
| Web Push (VAPID) & notifikasi
|--------------------------------------------------------------------------
|
| Buat pasangan kunci dengan: php artisan push:vapid-keys
| lalu isi VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY, VAPID_SUBJECT di .env.
| Tanpa kunci, Web Push nonaktif; notifikasi in-app tetap berjalan.
|
*/

return [

    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // mailto: atau https: kontak pengelola (diminta layanan push browser).
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@example.com'),
    ],

    // Detik pesan disimpan layanan push bila perangkat offline.
    'ttl' => 3600,

    // Langganan dihapus setelah sekian kegagalan berturut-turut (selain 404/410).
    'max_failures' => 5,

    // Interval polling notifikasi in-app di dashboard (detik).
    'poll_interval' => 20,

];
