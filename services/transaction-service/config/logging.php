<?php

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;

return [
    'default' => 'cluster',
    'channels' => [
        // Satu berkas JSON Lines untuk semua service, agar satu correlation_id bisa dilacak utuh.
        'cluster' => [
            'driver' => 'monolog',
            'handler' => StreamHandler::class,
            'handler_with' => ['stream' => env('CLUSTER_LOG', base_path('../../logs/cluster.jsonl'))],
            'formatter' => JsonFormatter::class,
            'level' => env('LOG_LEVEL', 'info'),
            'tap' => [App\Services\TagServiceName::class],
        ],
    ],
];
