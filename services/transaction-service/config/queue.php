<?php

return [
    'default' => 'broker',
    'connections' => [
        'broker' => [
            'driver' => 'database',
            'connection' => 'broker',
            'table' => 'jobs',
            'queue' => 'transactions',
            'retry_after' => 90,
            'after_commit' => false,
        ],
    ],
    'batching' => ['database' => 'broker', 'table' => 'job_batches'],
    // Dead Letter Queue: job yang habis percobaannya masuk ke sini.
    'failed' => ['driver' => 'database-uuids', 'database' => 'broker', 'table' => 'failed_jobs'],
];
