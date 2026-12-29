<?php

return [
    'node' => env('APP_NODE_NAME', 'node-1'),
    'auth_url' => rtrim(env('AUTH_URL', 'http://127.0.0.1:8000'), '/'),
    'internal_key' => env('INTERNAL_KEY'),
];
