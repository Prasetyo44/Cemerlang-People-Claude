<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Alamat proxy/load balancer di depan aplikasi (misalnya Nginx, Cloudflare, atau GitHub Codespaces), dipisah koma.
    | Isi "*" bila proxy tidak punya alamat tetap. Dibutuhkan agar alamat https dan IP karyawan terbaca benar.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
