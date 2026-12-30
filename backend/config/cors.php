<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'up'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(array_map(
        'trim',
        explode(',', (string) env('FRONTEND_URL', 'http://localhost:8081,http://localhost:19006,http://localhost:3000'))
    )),

    'allowed_origins_patterns' => [
        '#^https://zoi-management-system(-[a-z0-9-]+)?\.vercel\.app$#',
    ],

    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'Origin', 'X-Requested-With', 'Idempotency-Key', 'X-Request-Id', 'If-None-Match'],

    'exposed_headers' => ['Content-Length', 'X-Request-Id', 'ETag', 'X-Server-Db-Ms', 'Server-Timing'],

    'max_age' => 86400,

    'supports_credentials' => false,
];
