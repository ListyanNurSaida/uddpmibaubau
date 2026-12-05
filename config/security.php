<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Keamanan Upload, Antivirus, Signed URL & Header HTTP (Task 20)
    |--------------------------------------------------------------------------
    */

    'av_scan_enabled' => (bool) env('CLAMAV_ENABLED', false),

    'av_binary' => env('CLAMAV_BINARY', 'clamscan'),

    'av_timeout_seconds' => 30,

    'block_executable_signatures' => true,

    'signed_url_ttl_minutes' => 15,

    'headers' => [
        'x_frame_options' => 'SAMEORIGIN',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'geolocation=(self), camera=(self), microphone=()',
        'hsts_max_age' => 31536000,
    ],

];
