<?php

/*
 * Pemasangan sekali jalan: periksa PHP -> tulis file .env -> pasang paket Laravel.
 * Tidak menyentuh MySQL. Database diisi sendiri dengan meng-import sql/plantcare_xampp.sql lewat phpMyAdmin.
 *
 * Opsi: --db-host=127.0.0.1  --db-port=3306  --db-user=root  --db-pass=...
 */

$root = dirname(__DIR__);
chdir($root);
$opt = getopt('', ['db-host:', 'db-port:', 'db-user:', 'db-pass:']);
$host = $opt['db-host'] ?? '127.0.0.1';
$port = $opt['db-port'] ?? '3306';
$rootUser = $opt['db-user'] ?? 'root';
$rootPass = $opt['db-pass'] ?? '';
$windows = PHP_OS_FAMILY === 'Windows';

foreach (['auth', 'transaction', 'worker'] as $name) {
    foreach (['bootstrap/cache', 'storage/app', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $sub) {
        @mkdir("$root/services/$name-service/$sub", 0775, true);
    }
}
@mkdir("$root/logs");
$logFile = "$root/logs/setup-error.txt";
@unlink($logFile);
@unlink("$root/logs/setup-selesai.txt");
set_exception_handler(fn (Throwable $e) => stop($e->getMessage()));

step('1/3 Memeriksa PHP');
if (PHP_VERSION_ID < 80200) {
    stop('Dibutuhkan PHP 8.2 ke atas, sedangkan yang dipakai PHP '.PHP_VERSION.' ('.PHP_BINARY.').');
}
$missing = array_filter(['pdo_mysql', 'mbstring', 'openssl', 'curl', 'fileinfo', 'tokenizer', 'dom'], fn ($e) => ! extension_loaded($e));
if ($missing) {
    stop('Ekstensi PHP belum aktif: '.implode(', ', $missing).'. Aktifkan di '.(php_ini_loaded_file() ?: 'php.ini').'.');
}
echo 'PHP '.PHP_VERSION." OK\n";

// Kunci antar-service dibuat acak sekali, lalu dipakai lagi pada pemasangan berikutnya.
$secretFile = "$root/secrets.json";
$secrets = is_file($secretFile) ? json_decode(file_get_contents($secretFile), true) : [];
$secrets['internal_key'] ??= bin2hex(random_bytes(20));
foreach (['auth', 'transaction', 'worker'] as $name) {
    $secrets['app_key_'.$name] ??= 'base64:'.base64_encode(random_bytes(32));
}
file_put_contents($secretFile, json_encode($secrets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

step('2/3 Menulis file .env');
$db = fn (string $prefix, string $name) => [
    $prefix.'_HOST' => $host, $prefix.'_PORT' => $port,
    $prefix.'_DATABASE' => $name, $prefix.'_USERNAME' => $rootUser, $prefix.'_PASSWORD' => $rootPass,
];
$broker = $db('BROKER', 'db_broker_laravel');
$base = fn (string $name) => ['APP_NAME' => "$name-service", 'APP_ENV' => 'local', 'APP_KEY' => $secrets['app_key_'.$name], 'APP_DEBUG' => 'false'];
$links = ['AUTH_URL' => 'http://127.0.0.1:8000', 'INTERNAL_KEY' => $secrets['internal_key']];

env("$root/services/auth-service/.env", $base('auth') + ['APP_NODE_NAME' => 'auth-1']
    + $db('DB', 'db_auth_laravel'));

$transaction = $base('transaction') + $db('DB', 'db_transaction_laravel') + $broker + $links;
env("$root/services/transaction-service/.env", ['APP_NODE_NAME' => 'transaction-callback'] + $transaction);
foreach ([1, 2, 3] as $n) {
    env("$root/services/transaction-service/.env.node$n", ['APP_ENV' => "node$n", 'APP_NODE_NAME' => "node-$n"] + $transaction);
}

env("$root/services/worker-service/.env", $base('worker') + ['APP_NODE_NAME' => 'worker-1']
    + $db('DB', 'db_worker_laravel') + $broker + $links
    + ['TRANSACTION_NODES' => 'http://127.0.0.1:8001,http://127.0.0.1:8002,http://127.0.0.1:8003']);
echo "6 file .env ditulis\n";

step('3/3 Memasang paket Laravel (perlu internet, bisa 10 menit)');
foreach (['auth', 'transaction', 'worker'] as $name) {
    $dir = "$root/services/$name-service";
    if (is_file("$dir/vendor/autoload.php")) {
        echo "$name-service: sudah terpasang\n";

        continue;
    }
    $php = [PHP_BINARY, ...(extension_loaded('zip') ? [] : ['-d', 'extension=zip'])];
    $composer = [...$php, composer($root, $windows)];
    $flags = ['--no-dev', '--no-interaction', '--no-progress', '--prefer-dist'];
    if (run([...$composer, 'install', ...$flags], $dir) !== 0) {
        echo "\nVersi terkunci gagal dipasang, mencoba versi Laravel 12 terbaru...\n";
        if (run([...$composer, 'update', ...$flags], $dir) !== 0) {
            stop("Composer gagal di services/$name-service. Periksa koneksi internet, lalu jalankan setup lagi.");
        }
    }
}

file_put_contents("$root/logs/setup-selesai.txt", date('c')."\n");
echo "\nSELESAI.\n";
echo "Bila belum, import sql/plantcare_xampp.sql di phpMyAdmin. Setelah itu jalankan ".($windows ? 'run-cluster.bat' : 'bash run-cluster.sh').".\n";

function step(string $title): void
{
    echo "\n=== $title ===\n";
}

function stop(string $message): never
{
    global $logFile;
    if ($logFile) {
        file_put_contents($logFile, "[GAGAL] $message\n", FILE_APPEND);
    }
    fwrite(STDERR, "\n[GAGAL] $message\n");
    exit(1);
}

function env(string $file, array $values): void
{
    $lines = array_map(fn ($k, $v) => $k.'="'.$v.'"', array_keys($values), $values);
    file_put_contents($file, "# Dibuat oleh scripts/setup.php. Jangan di-commit.\n".implode("\n", $lines)."\n");
}

function run(array $command, string $dir): int
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $dir);

    return is_resource($process) ? proc_close($process) : 1;
}

function composer(string $root, bool $windows): string
{
    $phar = "$root/composer.phar";
    if (is_file($phar)) {
        return $phar;
    }
    echo "Mengunduh Composer...\n";
    $url = 'https://getcomposer.org/download/latest-stable/composer.phar';
    $curl = $windows ? 'curl.exe' : 'curl';
    run([$curl, '-fsSL', '-o', "$phar.tmp", $url], $root);
    run([$curl, '-fsSL', '-o', "$phar.sha256", "$url.sha256"], $root);
    $expected = is_file("$phar.sha256") ? strtok(trim(file_get_contents("$phar.sha256")), ' ') : '';
    $valid = is_file("$phar.tmp") && $expected && hash_equals($expected, hash_file('sha256', "$phar.tmp"));
    @unlink("$phar.sha256");
    if (! $valid) {
        @unlink("$phar.tmp");
        stop('Composer gagal diunduh. Unduh composer.phar dari https://getcomposer.org/download/ ke folder ini, lalu ulangi.');
    }
    rename("$phar.tmp", $phar);

    return $phar;
}
