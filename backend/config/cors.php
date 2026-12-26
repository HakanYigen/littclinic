<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    | Panel ve API aynı origin'den sunulur (Bearer token). Tarayıcıdan farklı
    | origin erişimi gerekmez; yalnızca APP_URL origin'ine izin verilir.
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter([
        rtrim((string) env('APP_URL', ''), '/'),
    ])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Token tabanlı kimlik doğrulama; çerez paylaşımı gerekmez.
    'supports_credentials' => false,
];
