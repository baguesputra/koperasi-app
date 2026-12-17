<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set TRUSTED_PROXIES di .env bila aplikasi berjalan di belakang reverse
    | proxy (Nginx/aaPanel/Cloudflare), mis. "127.0.0.1" atau "*". Kosongkan
    | (null) apabila menerima traffic langsung tanpa proxy.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
