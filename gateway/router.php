<?php

/*
 * Gateway cadangan bila Nginx belum terpasang:
 *   php -S 0.0.0.0:8080 -t frontend gateway/router.php
 *
 * Tugasnya sama dengan nginx.conf: menyajikan /frontend, membagi trafik round-robin ke tiga node,
 * dan melewati node yang mati (2 kali gagal -> diistirahatkan 10 detik).
 */

const MAX_FAILS = 2;
const FAIL_TIMEOUT = 10;
const STATE_FILE = __DIR__.'/../logs/gateway-state.json';

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (! str_starts_with($path, '/api/')) {
    $root = realpath(__DIR__.'/../frontend');
    $file = realpath($root.($path === '/' ? '/index.html' : $path));
    $servable = $file && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && ! str_contains($path, '/.');
    if ($servable) {
        return false; // disajikan langsung oleh server bawaan PHP
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Halaman tidak ditemukan.';

    return true;
}

$cid = $_SERVER['HTTP_X_CORRELATION_ID'] ?? '';
if (! preg_match('/^[A-Za-z0-9._-]{8,64}$/', $cid)) {
    $cid = bin2hex(random_bytes(16));
}

if (str_starts_with($path, '/api/internal')) {
    reply(404, 'Data tidak ditemukan.', $cid);

    return true;
}

$service = match (true) {
    (bool) preg_match('#^/api/auth(/|$)#', $path) => 'auth',
    (bool) preg_match('#^/api/(notifications|reminders|audit-logs|monitor|admin)(/|$)#', $path) => 'worker',
    default => 'transaction',
};
forward($service, $cid);

return true;

function forward(string $service, string $cid): void
{
    $nodes = (require __DIR__.'/nodes.php')[$service];
    $method = $_SERVER['REQUEST_METHOD'];
    $body = file_get_contents('php://input');

    $headers = ['Accept: application/json', 'X-Correlation-ID: '.$cid, 'X-Forwarded-For: '.$_SERVER['REMOTE_ADDR'], 'Expect:'];
    foreach (['Authorization' => 'HTTP_AUTHORIZATION', 'Content-Type' => 'CONTENT_TYPE', 'Idempotency-Key' => 'HTTP_IDEMPOTENCY_KEY'] as $name => $key) {
        if (! empty($_SERVER[$key])) {
            $headers[] = $name.': '.$_SERVER[$key];
        }
    }
    // Permintaan yang mungkin sudah sempat diproses hanya diulang bila aman diulang.
    $repeatable = $method === 'GET' || ! empty($_SERVER['HTTP_IDEMPOTENCY_KEY']);

    foreach (order($service, $nodes) as $node) {
        $responseHeaders = [];
        $ch = curl_init($node.$_SERVER['REQUEST_URI']);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_PROXY => '',
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$responseHeaders) {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $result = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $connected = curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0;
        unset($ch);

        if ($result !== false && ! in_array($status, [502, 504], true)) {
            mark($node, true);
            http_response_code($status);
            header('Content-Type: '.($responseHeaders['content-type'] ?? 'application/json'));
            header('X-Correlation-ID: '.$cid);
            foreach (['X-Served-By', 'X-Idempotent-Replayed', 'Retry-After'] as $name) {
                if (isset($responseHeaders[strtolower($name)])) {
                    header($name.': '.$responseHeaders[strtolower($name)]);
                }
            }
            echo $result;

            return;
        }
        mark($node, false);
        if ($connected && ! $repeatable) {
            break;
        }
    }

    reply(503, 'Layanan sedang tidak tersedia. Coba lagi sebentar.', $cid);
}

/** Urutan node: round-robin, node yang sedang diistirahatkan ditaruh paling belakang. */
function order(string $service, array $nodes): array
{
    return state(function (array &$state) use ($service, $nodes) {
        $start = $state['rr'][$service] ?? 0;
        $rotated = array_merge(array_slice($nodes, $start), array_slice($nodes, 0, $start));
        $resting = array_filter($rotated, fn ($n) => ($state['down'][$n]['until'] ?? 0) > time());
        $ordered = array_values(array_merge(array_diff($rotated, $resting), $resting));
        $state['rr'][$service] = (array_search($ordered[0], $nodes, true) + 1) % count($nodes);

        return $ordered;
    });
}

function mark(string $node, bool $ok): void
{
    state(function (array &$state) use ($node, $ok) {
        if ($ok) {
            unset($state['down'][$node]);

            return;
        }
        $fails = ($state['down'][$node]['fails'] ?? 0) + 1;
        $state['down'][$node] = ['fails' => $fails, 'until' => $fails >= MAX_FAILS ? time() + FAIL_TIMEOUT : 0];
    });
}

/** Membaca dan menulis state gateway di bawah kunci berkas. */
function state(callable $fn): mixed
{
    $file = fopen(STATE_FILE, 'c+');
    flock($file, LOCK_EX);
    $state = json_decode((string) stream_get_contents($file), true) ?: [];
    $result = $fn($state);
    ftruncate($file, 0);
    rewind($file);
    fwrite($file, json_encode($state));
    fflush($file);
    flock($file, LOCK_UN);
    fclose($file);

    return $result;
}

function reply(int $status, string $message, string $cid): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('X-Correlation-ID: '.$cid);
    header('X-Served-By: gateway');
    echo json_encode(['success' => false, 'message' => $message]);
}
