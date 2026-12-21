<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Midtrans
    |--------------------------------------------------------------------------
    |
    | Placeholder untuk issue pembayaran. Invoice manual tetap jalur utama.
    | Jangan isi kunci production sebelum akun merchant terverifikasi.
    |
    */

    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    'is_sanitized' => (bool) env('MIDTRANS_IS_SANITIZED', true),
    'is_3ds' => (bool) env('MIDTRANS_IS_3DS', true),
    'notification_per_minute' => (int) env('MIDTRANS_NOTIFICATION_PER_MINUTE', 60),

];
