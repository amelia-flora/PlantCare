<?php

/*
 * Uji langsung ke cluster yang sedang menyala (jalankan run-cluster dulu).
 *   php tests/uji_cluster.php            uji dasar, sekitar 15 detik
 *   php tests/uji_cluster.php --lengkap  ditambah simulasi node mati, Auth mati, dan rollback Saga (sekitar 2 menit)
 *
 * Memakai akun baru setiap kali, jadi data akun demo tidak berubah.
 */

const GATEWAY = 'http://127.0.0.1:8080';
$root = dirname(__DIR__);
$windows = PHP_OS_FAMILY === 'Windows';
$failed = 0;
$token = '';

if (api('GET', '/api/health')['status'] !== 200) {
    exit("Gateway di port 8080 belum siap. Jalankan run-cluster dulu.\n");
}

title('Load balancing');
$nodes = served(9);
check('Trafik terbagi ke node-1, node-2, node-3', count($nodes) === 3, json_encode($nodes));

title('Autentikasi');
$name = 'uji-'.bin2hex(random_bytes(4));
$r = api('POST', '/api/auth/register', ['username' => $name, 'password' => 'rahasia1']);
check('Registrasi', $r['status'] === 201);
check('Username ganda ditolak', api('POST', '/api/auth/register', ['username' => $name, 'password' => 'rahasia1'])['status'] === 422);
check('Kata sandi salah ditolak', api('POST', '/api/auth/login', ['username' => $name, 'password' => 'salah123'])['status'] === 401);
check('Tanpa token ditolak', api('GET', '/api/plants')['status'] === 401);
$token = $r['json']['data']['token'] ?? '';
check('Bukan admin tidak bisa membuka DLQ', api('GET', '/api/admin/dlq')['status'] === 403);
check('Endpoint internal tertutup dari gateway', api('GET', '/api/internal/schedules/due')['status'] === 404);

title('Tanaman & idempotency');
$plant = ['name' => 'Uji <b>Aglaonema</b>', 'category' => 'Tanaman Indoor', 'location' => 'Teras', 'watering_frequency' => 3, 'fertilizing_frequency' => 30];
check('Tanpa Idempotency-Key ditolak', api('POST', '/api/plants', $plant)['status'] === 400);
$key = key_();
$a = api('POST', '/api/plants', $plant, $key);
$b = api('POST', '/api/plants', $plant, $key);
check('Kunci sama menghasilkan satu tanaman', $a['status'] === 201 && $a['json'] == $b['json'] && count(api('GET', '/api/plants')['json']['data']) === 1);
check('Pengulangan ditandai X-Idempotent-Replayed', ($b['headers']['x-idempotent-replayed'] ?? '') === 'true');
$plantId = $a['json']['data']['id'];
$schedule = $a['json']['data']['watering_schedule'];
$sid = $schedule['id'];

title('Tandai selesai & Saga');
$key = key_();
$trace = 'uji-trace-'.bin2hex(random_bytes(6));
$codes = array_column(multi(5, 'POST', "/api/schedules/$sid/complete", $key, $trace), 'status');
check('5 klik serentak: tidak ada galat server', max($codes) < 500, json_encode($codes));
check('Klik lagi dengan kunci baru ditolak (409)', api('POST', "/api/schedules/$sid/complete", [], key_())['status'] === 409);
$h = api('GET', '/api/history')['json'];
check('Hanya satu riwayat tercatat', $h['stats']['total'] === 1);
$next = schedule($sid)['next_date'];
check('Jadwal maju satu kali saja', $next === date_id('+3 days'), $next);
check('Saga: pending menjadi confirmed', wait(fn () => api('GET', '/api/history')['json']['data'][0]['saga_status'] === 'confirmed', 15));

$services = [];
foreach (file("$root/logs/cluster.jsonl") as $line) {
    $entry = json_decode($line, true);
    if (($entry['extra']['correlation_id'] ?? '') === $trace) {
        $services[$entry['extra']['service']] = true;
    }
}
check('Satu X-Correlation-ID terlacak di 3 service', count($services) === 3, implode(', ', array_keys($services)));

check('Batalkan selesai', api('POST', "/api/schedules/$sid/undo", [])['status'] === 200);
check('Jadwal kembali, riwayat terhapus', schedule($sid)['next_date'] === $schedule['next_date'] && api('GET', '/api/history')['json']['stats']['total'] === 0);

title('Notifikasi otomatis');
api('PUT', '/api/notifications/preferences', ['enable_in_app' => true, 'enable_browser' => false, 'remind_hour' => '00:00']);
api('PUT', "/api/schedules/$sid", ['next_date' => date_id('-2 days'), 'frequency_days' => 3]);
artisan('worker', 'reminders:scan');
check('Jadwal terlambat memunculkan notifikasi', wait(fn () => (api('GET', '/api/notifications')['json']['unread_count'] ?? 0) === 1, 15));
artisan('worker', 'reminders:scan');
sleep(3);
$n = api('GET', '/api/notifications')['json'];
check('Pemindaian ulang tidak membuat duplikat', count($n['data']) === 1 && $n['data'][0]['trigger_type'] === 'overdue');
api('PATCH', '/api/notifications/'.$n['data'][0]['id'].'/read', []);
check('Tandai dibaca', api('GET', '/api/notifications')['json']['unread_count'] === 0);

title('Isolasi antar-pengguna');
$mine = $token;
$token = api('POST', '/api/auth/register', ['username' => $name.'-b', 'password' => 'rahasia1'])['json']['data']['token'];
check('Tanaman orang lain tidak terbaca', api('GET', "/api/plants/$plantId")['status'] === 404);
check('Jadwal orang lain tidak bisa ditandai', api('POST', "/api/schedules/$sid/complete", [], key_())['status'] === 404);
$token = $mine;

if (in_array('--lengkap', $argv, true)) {
    title('Node-2 dimatikan');
    kill_port(8002);
    $nodes = served(12);
    check('Semua request tetap berhasil lewat node-1 & node-3', array_sum($nodes) === 12 && ! isset($nodes['node-2']), json_encode($nodes));
    $down = array_column(array_filter(api('GET', '/api/monitor/status')['json']['data']['nodes'], fn ($x) => $x['status'] === 'down'), 'node');
    check('Monitor menandai node-2 mati', $down === ['node-2'], json_encode($down));
    start_node('2');
    check('Node-2 kembali melayani', wait(fn () => isset(served(3)['node-2']), 30));

    title('Auth Service dimatikan (circuit breaker)');
    served(6); // pastikan identitas sudah tersimpan
    kill_port(8000);
    $codes = array_map(fn () => api('GET', '/api/plants')['status'], range(1, 8));
    check('Pengguna yang sudah masuk tetap dilayani', array_unique($codes) === [200], json_encode($codes));
    check('Circuit breaker auth-service OPEN', breaker('auth-service') !== 'CLOSED', breaker('auth-service'));
    start_node('auth');
    check('Circuit breaker kembali CLOSED', wait(function () {
        api('GET', '/api/plants');

        return breaker('auth-service') === 'CLOSED';
    }, 40));

    title('Rollback Saga & DLQ');
    $before = schedule($sid)['next_date'];
    $dlq = api('GET', '/api/monitor/status')['json']['data']['queue']['failed'];
    artisan('worker', 'saga:simulate on');
    api('POST', "/api/schedules/$sid/complete", [], key_());
    $ok = wait(fn () => (api('GET', '/api/history')['json']['data'][0]['saga_status'] ?? '') === 'failed', 60);
    artisan('worker', 'saga:simulate off');
    check('Riwayat menjadi failed setelah percobaan ulang 2, 5, 10 detik', $ok);
    check('Jadwal dikembalikan', schedule($sid)['next_date'] === $before);
    check('Job masuk Dead Letter Queue', api('GET', '/api/monitor/status')['json']['data']['queue']['failed'] === $dlq + 1);
    check('Pengguna diberi tahu', wait(fn () => in_array('care-failed', array_column(api('GET', '/api/notifications')['json']['data'], 'trigger_type'), true), 10));
}

title('Beres-beres');
check('Hapus tanaman', api('DELETE', "/api/plants/$plantId")['status'] === 200);
check('Notifikasi tanaman ikut terhapus (plant.deleted)', wait(fn () => api('GET', '/api/notifications')['json']['data'] === [], 15));
check('Logout', api('POST', '/api/auth/logout', [])['status'] === 200);
check('Token lama tidak berlaku lagi', api('GET', '/api/plants')['status'] === 401);

echo $failed ? "\n$failed pemeriksaan GAGAL\n" : "\nSemua pemeriksaan LULUS\n";
exit($failed ? 1 : 0);

function handle(string $method, string $path, ?array $body, ?string $key, ?string $cid, array &$headers): CurlHandle
{
    global $token;
    $send = ['Accept: application/json', 'Content-Type: application/json'];
    $token !== '' && $send[] = "Authorization: Bearer $token";
    $key && $send[] = "Idempotency-Key: $key";
    $cid && $send[] = "X-Correlation-ID: $cid";
    $ch = curl_init(GATEWAY.$path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $send, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '',
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower($k)] = trim($v);
            }

            return strlen($line);
        },
    ]);
    $body !== null && curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode((object) $body));

    return $ch;
}

function api(string $method, string $path, ?array $body = null, ?string $key = null): array
{
    $headers = [];
    $ch = handle($method, $path, $body, $key, null, $headers);
    $raw = curl_exec($ch);

    return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'json' => json_decode((string) $raw, true), 'headers' => $headers];
}

/** Mengirim request yang sama secara serentak. */
function multi(int $n, string $method, string $path, string $key, string $cid): array
{
    $mh = curl_multi_init();
    $headers = [];
    $handles = array_map(fn () => handle($method, $path, [], $key, $cid, $headers), range(1, $n));
    array_map(fn ($ch) => curl_multi_add_handle($mh, $ch), $handles);
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running);

    return array_map(fn ($ch) => ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE)], $handles);
}

function served(int $n): array
{
    $count = [];
    for ($i = 0; $i < $n; $i++) {
        $r = api('GET', '/api/health');
        $node = $r['status'] === 200 ? $r['headers']['x-served-by'] : 'gagal-'.$r['status'];
        $count[$node] = ($count[$node] ?? 0) + 1;
    }
    ksort($count);

    return array_filter($count, fn ($k) => ! str_starts_with($k, 'gagal'), ARRAY_FILTER_USE_KEY);
}

function schedule(int $id): array
{
    $rows = api('GET', '/api/schedules?mode=watering')['json']['data'];

    return array_values(array_filter($rows, fn ($s) => $s['id'] === $id))[0];
}

function breaker(string $service): string
{
    $rows = api('GET', '/api/monitor/status')['json']['data']['circuit_breakers'];

    return array_column($rows, 'state', 'service_name')[$service] ?? 'CLOSED';
}

function wait(callable $condition, int $seconds): bool
{
    for ($end = time() + $seconds; time() <= $end; usleep(500000)) {
        if ($condition()) {
            return true;
        }
    }

    return false;
}

function artisan(string $service, string $command): void
{
    global $root;
    $p = proc_open([PHP_BINARY, "$root/services/$service-service/artisan", ...explode(' ', $command)], [1 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    proc_close($p);
}

function kill_port(int $port): void
{
    global $windows;
    exec($windows
        ? "powershell -NoProfile -Command \"Get-NetTCPConnection -LocalPort $port -State Listen | ForEach-Object { Stop-Process -Id \$_.OwningProcess -Force }\""
        : "fuser -k -TERM $port/tcp 2>/dev/null || kill \$(lsof -ti tcp:$port -s tcp:listen)");
    sleep(1);
}

function start_node(string $name): void
{
    global $root, $windows;
    if ($windows) {
        proc_close(proc_open('"'.$root.'\\scripts\\node.bat" '.$name, [], $pipes));
    } elseif ($name === 'auth') {
        exec("cd '$root' && nohup php services/auth-service/artisan serve --host=127.0.0.1 --port=8000 --no-reload >logs/auth.out 2>&1 & echo \$! > '$root/logs/pids/auth.pid'");
    } else {
        exec("bash '$root/run-cluster.sh' node $name");
    }
}

function date_id(string $offset): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->modify($offset)->format('Y-m-d');
}

function key_(): string
{
    return bin2hex(random_bytes(16));
}

function title(string $text): void
{
    echo "\n$text\n";
}

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;
    $failed += $ok ? 0 : 1;
    echo ($ok ? '  [LULUS] ' : '  [GAGAL] ').$label.($detail !== '' ? " ($detail)" : '')."\n";
}
