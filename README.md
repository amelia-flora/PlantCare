# PlantCare: Sistem Terdistribusi (Laravel 12, MySQL, Nginx, tanpa Docker)

## Menjalankan di Windows

**Sekali saja, saat pertama:**

1. Nyalakan **MySQL** dan **Apache** di XAMPP, buka <http://localhost/phpmyadmin>.
2. Di halaman depan phpMyAdmin (jangan memilih database), klik **Import**, pilih `sql/plantcare_xampp.sql`, lalu klik **Import/Go**.
3. Klik dua kali **`setup.bat`**, tunggu sampai muncul **SELESAI** (perlu internet, bisa 10 menit).

**Setiap mau memakai:** nyalakan MySQL di XAMPP, klik dua kali **`run-cluster.bat`**, buka <http://localhost:8080>.

| Akun demo | Kata sandi | Isi |
|---|---|---|
| `admin` | `123456` | 8 tanaman contoh, bisa membuka endpoint admin |
| `plantlover` | `123456` | kosong |

Untuk mematikan semuanya, jalankan `stop-cluster.bat`. Di Linux/macOS: import SQL, `php scripts/setup.php`, `bash run-cluster.sh`, `bash stop-cluster.sh`.

Port 8000–8004 dan 8080 sama dengan proyek CodeIgniter 4, jadi keduanya tidak bisa menyala bersamaan. Database proyek ini berakhiran `_laravel`, terpisah dari database lain di XAMPP. Meng-import ulang file SQL akan **mengosongkan** keempat database itu ke data contoh.

## Arsitektur

```
Browser -> Gateway :8080 -+-> Auth Service        :8000              db_auth_laravel
           (Nginx / PHP)  +-> Transaction Service :8001 :8002 :8003  db_transaction_laravel
                          +-> Worker Service      :8004              db_worker_laravel
                                    |
              antrean, DLQ, circuit breaker: db_broker_laravel
```

| Folder | Isi |
|---|---|
| `frontend/` | 7 halaman HTML, CSS, JS. Semua data lewat `js/api.js` |
| `gateway/` | `nginx.conf`, dan `router.php` sebagai cadangan bila Nginx tidak ada |
| `services/auth-service/` | Registrasi, login, logout, verifikasi token (Sanctum, Bcrypt) |
| `services/transaction-service/` | Tanaman, jadwal, riwayat, dasbor |
| `services/worker-service/` | Notifikasi, pengingat, log audit, monitor, DLQ |
| `logs/cluster.jsonl` | Log JSON gabungan semua service |

Gateway bawaan memakai PHP. Untuk memakai Nginx, jalankan `pasang-nginx.bat` sekali, lalu nyalakan ulang cluster.

## Letak tiap konsep di kode

| Konsep | Berkas |
|---|---|
| Load balancing & failover | `gateway/nginx.conf`, `gateway/router.php` |
| `X-Served-By`, `X-Correlation-ID` | `app/Http/Middleware/CorrelationIdMiddleware.php` (tiap service) |
| Panggilan sinkron, timeout 3 detik | `app/Services/ServiceClient.php` |
| Circuit breaker | `app/Services/CircuitBreaker.php` |
| Idempotency | `transaction-service/app/Http/Middleware/IdempotencyMiddleware.php` |
| Saga, langkah awal | `transaction-service/app/Http/Controllers/ScheduleController.php` (`complete`) |
| Saga, konfirmasi & kompensasi | `app/Services/DomainEventHandler.php` (transaction dan worker) |
| Outbox: event tidak hilang saat broker mati | `transaction-service/app/Services/Outbox.php` |
| Retry 2, 5, 10 detik & DLQ | `app/Jobs/HandleDomainEvent.php`, tabel `failed_jobs` |
| Notifikasi otomatis & anti-duplikat | `worker-service/app/Console/Commands/ScanReminders.php`, `app/Jobs/SendCareReminder.php` |
| Database per service | `sql/plantcare_xampp.sql`, `config/database.php` (tiap service) |

## Skenario demo

| Yang ditunjukkan | Caranya |
|---|---|
| Load balancing | Muat ulang halaman beberapa kali, lihat label `node-1/2/3` di topbar |
| Node mati | `matikan-node.bat 2`, aplikasi tetap jalan. Nyalakan lagi: `nyalakan-node.bat 2` |
| Status cluster | <http://localhost:8080/api/monitor/status> |
| Rollback Saga | Di `services\worker-service`: `php artisan saga:simulate on`, tandai satu tanaman selesai, tunggu ±20 detik, lihat Riwayat. Lalu `php artisan saga:simulate off` |
| Pengingat tanpa menunggu jadwal | Di `services\worker-service`: `php artisan reminders:scan` |
| Tracing | Cari satu `correlation_id` di `logs/cluster.jsonl` |
| Semua sekaligus | `uji-cluster.bat --lengkap` |
| Uji beban | `D:\xampp\apache\bin\ab.exe -n 300 -c 20 http://127.0.0.1:8080/api/health` |

Pengingat dikirim mulai pukul 07.00. Jamnya bisa diubah per pengguna lewat `PUT /api/notifications/preferences` (`remind_hour`).

## API (lewat gateway)

| Endpoint | Keterangan |
|---|---|
| `POST /api/auth/register`, `/login`, `/logout`, `GET /api/auth/verify` | |
| `GET /api/dashboard/summary` | |
| `GET/POST /api/plants`, `GET/PUT/DELETE /api/plants/{id}` | POST wajib `Idempotency-Key` |
| `GET /api/schedules?mode=watering`, `PUT /api/schedules/{id}` | mode: `watering` atau `fertilizing` |
| `POST /api/schedules/{id}/complete`, `/undo` | complete wajib `Idempotency-Key` |
| `GET/POST /api/history`, `PUT/DELETE /api/history/{id}` | POST wajib `Idempotency-Key` |
| `GET /api/notifications`, `PATCH /{id}/read`, `POST /read-all`, `GET/PUT /preferences` | |
| `GET /api/audit-logs`, `GET /api/admin/dlq`, `POST /api/admin/dlq/{uuid}/retry` | khusus admin |
| `GET /api/health`, `GET /api/monitor/status` | tanpa login |

## Keputusan desain (CAP)

- **Auth Service mati:** pengguna yang terverifikasi dalam 5 menit terakhir tetap dilayani. Konsekuensinya, token yang baru dicabut bisa bertahan sampai 5 menit selama Auth mati.
- **Worker mati:** perawatan tetap tercatat dengan status "Menunggu" dan dikonfirmasi setelah worker menyala lagi (eventual consistency).
- **MySQL adalah satu titik kegagalan.** Ketiga node transaksi berbagi satu database, sesuai rancangan.
- **Backoff 2, 5, 10 detik** dipakai untuk pekerjaan latar belakang. Permintaan pengguna gagal cepat agar halaman tidak menggantung.

## Multi-laptop (LAN)

1. Di laptop service, jalankan `php artisan serve` dengan `--host=0.0.0.0` dan izinkan portnya di Windows Firewall.
2. Ganti `127.0.0.1` dengan IP laptop itu di `gateway/nodes.php` dan `gateway/nginx.conf`.
3. Sesuaikan `AUTH_URL`, `TRANSACTION_NODES`, `DB_HOST`, dan `BROKER_HOST` di file `.env`. MySQL juga harus mengizinkan user dari IP laptop lain.
4. Perangkat lain di Wi-Fi yang sama membuka `http://<IP laptop gateway>:8080`.

Ganti kata sandi akun demo sebelum dibuka ke jaringan bersama.
