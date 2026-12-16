<?php
// CORS : React (Vite) a le droit d'appeler l'API. Liste modifiable via FRONTEND_URL (séparée par des virgules).
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_map('trim', explode(',', env('FRONTEND_URL', 'http://localhost:5173,http://127.0.0.1:5173'))),
    // En local uniquement : localhost et réseaux privés (192.168.x.x, 10.x.x.x, 172.16-31.x.x) pour tester depuis un téléphone.
    'allowed_origins_patterns' => env('APP_ENV') === 'local'
        ? ['#^http://(localhost|127\.0\.0\.1|192\.168\.\d+\.\d+|10\.\d+\.\d+\.\d+|172\.(1[6-9]|2\d|3[01])\.\d+\.\d+)(:\d+)?$#']
        : [],
    'allowed_headers' => ['Content-Type', 'Accept', 'Authorization', 'X-Exploitation-Id', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
