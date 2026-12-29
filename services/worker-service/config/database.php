<?php

$mysql = fn (string $prefix) => [
    'driver' => 'mysql',
    'host' => env($prefix.'_HOST', '127.0.0.1'),
    'port' => env($prefix.'_PORT', '3306'),
    'database' => env($prefix.'_DATABASE'),
    'username' => env($prefix.'_USERNAME'),
    'password' => env($prefix.'_PASSWORD'),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'prefix' => '',
    'strict' => true,
    'engine' => 'InnoDB',
    'options' => [PDO::ATTR_TIMEOUT => 3],
];

return [
    'default' => 'mysql',
    'connections' => [
        // Database milik service ini sendiri.
        'mysql' => $mysql('DB'),
        // Broker bersama (antrean, DLQ, circuit breaker). Bukan tempat data bisnis.
        'broker' => $mysql('BROKER'),
    ],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => false],
];
