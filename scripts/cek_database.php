<?php

/* Dijalankan run-cluster.bat: memastikan MySQL menyala dan file SQL sudah di-import. Hanya membaca. */

$env = parse_ini_file(__DIR__.'/../services/auth-service/.env', false, INI_SCANNER_RAW) ?: [];
try {
    $pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']}", $env['DB_USERNAME'], $env['DB_PASSWORD'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (PDOException $e) {
    exit(fail("MySQL belum bisa dihubungi. Nyalakan MySQL di XAMPP Control Panel.\n".$e->getMessage()));
}
foreach (['db_auth_laravel.users', 'db_transaction_laravel.plants', 'db_worker_laravel.notifications', 'db_broker_laravel.jobs'] as $table) {
    try {
        $pdo->query("SELECT 1 FROM $table LIMIT 1");
    } catch (PDOException) {
        exit(fail("Tabel $table tidak ada. Import sql/plantcare_xampp.sql lewat phpMyAdmin dulu."));
    }
}

function fail(string $message): int
{
    fwrite(STDERR, "\n[GAGAL] $message\n");

    return 1;
}
