<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | El frontend Angular corre en otro puerto durante desarrollo
    | (ng serve = localhost:4200) que la API de Laravel (localhost:8000),
    | así que el navegador exige CORS para permitir esas llamadas.
    |
    | Como la autenticación es por token Bearer (Sanctum), no por cookies,
    | 'supports_credentials' se queda en false — no hay riesgo de seguridad
    | en permitir varios orígenes.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => explode(',', env('CORS_ALLOWED_ORIGINS', 'http://localhost:4200,http://127.0.0.1:4200')),

    // Cualquier puerto de localhost (PC 4200, Ionic 8100, APP del cliente 8200…)
    // sin tener que editar el .env. Se puede porque la API autentica con token
    // Bearer, no con cookies: CORS aquí no protege ninguna sesión.
    'allowed_origins_patterns' => ['#^http://(localhost|127\.0\.0\.1)(:\d+)?$#'],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
