<?php

namespace App\Jobs;

use App\Services\DomainEventHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Event reminder.due: membuat satu notifikasi per jadwal per hari. */
class SendCareReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [2, 5, 10];

    public function __construct(public array $schedule, public string $correlationId)
    {
        $this->onQueue('notifications');
    }

    public static function dedupKey(array $s): string
    {
        return implode(':', [$s['user_id'], $s['plant_id'], $s['mode'], $s['status'], today()->toDateString()]);
    }

    public function handle(DomainEventHandler $events): void
    {
        $s = $this->schedule;
        $water = $s['mode'] === 'watering';
        $title = ($water ? 'Waktunya menyiram ' : 'Waktunya memupuk ').$s['plant_name'];
        $verb = $water ? 'Penyiraman' : 'Pemupukan';
        $message = $s['status'] === 'overdue'
            ? "{$verb} {$s['plant_name']} di {$s['plant_location']} sudah terlambat sejak {$s['next_date']}."
            : "{$verb} {$s['plant_name']} di {$s['plant_location']} dijadwalkan hari ini ({$s['time_slot']}).";

        $created = DB::transaction(function () use ($s, $title, $message, $events) {
            // dedup_key bersifat unique: job yang sama dua kali tidak menghasilkan dua notifikasi.
            $inserted = DB::table('notifications')->insertOrIgnore([
                'user_id' => $s['user_id'], 'plant_id' => $s['plant_id'], 'mode' => $s['mode'],
                'title' => $title, 'message' => $message, 'trigger_type' => $s['status'],
                'dedup_key' => self::dedupKey($s), 'created_at' => now(),
            ]);
            if ($inserted) {
                $events->remind($s, $s['next_date'], 'sent');
            }

            return $inserted === 1;
        });

        if ($created) {
            Log::info('reminder.due', ['user_id' => $s['user_id'], 'plant_id' => $s['plant_id'], 'mode' => $s['mode']]);
            // Simulasi pengiriman email/WhatsApp: hanya dicetak di terminal worker.
            if (defined('STDOUT')) {
                fwrite(STDOUT, "  [SIMULASI EMAIL/WA] user #{$s['user_id']}: {$title}. {$message}".PHP_EOL);
            }
        }
    }

    public function displayName(): string
    {
        return 'reminder.due';
    }
}
