<?php

$list = fn (string $value) => array_values(array_filter(array_map(fn ($u) => rtrim(trim($u), '/'), explode(',', $value))));

return [
    'node' => env('APP_NODE_NAME', 'worker-1'),
    'auth_url' => rtrim(env('AUTH_URL', 'http://127.0.0.1:8000'), '/'),
    'transaction_nodes' => $list(env('TRANSACTION_NODES', 'http://127.0.0.1:8001,http://127.0.0.1:8002,http://127.0.0.1:8003')),
    'internal_key' => env('INTERNAL_KEY'),
    'cluster_log' => env('CLUSTER_LOG', base_path('../../logs/cluster.jsonl')),
];
