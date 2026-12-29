<?php

namespace App\Services;

use App\Jobs\HandleDomainEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Penerima event dari transaction-service. Tiap event ditulis ke audit_logs dengan
 * unique (event_name, event_id), jadi event yang terkirim dua kali hanya berefek sekali.
 */
class DomainEventHandler
{
    public const FAILURE_FLAG = 'saga:simulate-failure';

    public function handle(HandleDomainEvent $job): void
    {
        Log::info('event.received', ['event' => $job->event, 'event_id' => $job->eventId]);

        match ($job->event) {
            'care.completed' => $this->careCompleted($job),
            'care.undone' => $this->careUndone($job),
            'plant.deleted' => $this->plantDeleted($job),
        };
    }

    /** Dipanggil setelah seluruh percobaan habis; job-nya sendiri sudah masuk DLQ. */
    public function failed(HandleDomainEvent $job, ?Throwable $e): void
    {
        Log::error('event.dead', ['event' => $job->event, 'event_id' => $job->eventId, 'error' => $e?->getMessage()]);
        if ($job->event !== 'care.completed') {
            return;
        }

        // Kompensasi Saga: transaction-service akan mengembalikan jadwal.
        $this->reply('care.failed', $job);

        $data = $job->data;
        $isManualHistory = empty($data['next_date']);
        $message = $isManualHistory
            ? "Catatan riwayat {$data['plant_name']} gagal dikonfirmasi. Silakan coba lagi."
            : "Perawatan {$data['plant_name']} gagal diproses, jadwalnya dikembalikan. Silakan coba lagi.";

        DB::transaction(function () use ($job, $data, $message) {
            if ($this->audit('care.failed', $job)) {
                DB::table('notifications')->insertOrIgnore([
                    'user_id' => $data['user_id'],
                    'plant_id' => $data['plant_id'],
                    'mode' => $data['mode'],
                    'title' => $isManualHistory ? 'Riwayat gagal dikonfirmasi' : 'Perawatan gagal dicatat',
                    'message' => $message,
                    'trigger_type' => 'care-failed',
                    'dedup_key' => 'care-failed:'.$job->eventId,
                    'created_at' => now(),
                ]);
            }
        });
    }

    private function careCompleted(HandleDomainEvent $job): void
    {
        if (Cache::get(self::FAILURE_FLAG)) {
            throw new RuntimeException('Kegagalan simulasi (saga:simulate on).');
        }

        $data = $job->data;
        $compensated = DB::transaction(function () use ($job, $data) {
            // Sudah dibatalkan pengguna, atau sudah dikompensasi lalu di-replay dari DLQ.
            if ($this->audited('care.undone', $job->eventId) || $this->audited('care.failed', $job->eventId)) {
                return true;
            }
            if ($this->audit('care.completed', $job) && $data['next_date']) {
                $this->remind($data, $data['next_date'], 'scheduled');
                // Pengingat lama untuk perawatan ini sudah tidak relevan.
                DB::table('notifications')->where('user_id', $data['user_id'])
                    ->where('plant_id', $data['plant_id'])->where('mode', $data['mode'])
                    ->whereIn('trigger_type', ['due-today', 'overdue'])->update(['is_read' => true]);
            }

            return false;
        });

        if ($compensated) {
            Log::info('saga.skipped', ['event_id' => $job->eventId]);

            return;
        }
        $this->reply('care.confirmed', $job);
    }

    private function careUndone(HandleDomainEvent $job): void
    {
        DB::transaction(function () use ($job) {
            if ($this->audit('care.undone', $job)) {
                DB::table('reminders')->where('plant_id', $job->data['plant_id'])->where('mode', $job->data['mode'])
                    ->where('remind_date', $job->data['next_date'])->update(['status' => 'cancelled']);
            }
        });
    }

    private function plantDeleted(HandleDomainEvent $job): void
    {
        DB::transaction(function () use ($job) {
            if ($this->audit('plant.deleted', $job)) {
                DB::table('reminders')->where('plant_id', $job->data['plant_id'])->update(['status' => 'cancelled']);
                DB::table('notifications')->where('plant_id', $job->data['plant_id'])->delete();
            }
        });
    }

    public function remind(array $data, string $date, string $status): void
    {
        DB::table('reminders')->upsert([[
            'user_id' => $data['user_id'], 'plant_id' => $data['plant_id'], 'mode' => $data['mode'],
            'remind_date' => $date, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]], ['plant_id', 'mode', 'remind_date'], ['status', 'updated_at']);
    }

    private function reply(string $event, HandleDomainEvent $job): void
    {
        HandleDomainEvent::dispatch($event, $job->eventId, $job->correlationId, ['history_id' => $job->data['history_id']])
            ->onQueue('transactions-callback');
    }

    private function audited(string $event, string $eventId): bool
    {
        return DB::table('audit_logs')->where('event_name', $event)->where('event_id', $eventId)->exists();
    }

    /** true bila event ini baru pertama kali diterima. */
    private function audit(string $event, HandleDomainEvent $job): bool
    {
        return DB::table('audit_logs')->insertOrIgnore([
            'correlation_id' => $job->correlationId,
            'event_name' => $event,
            'event_id' => $job->eventId,
            'actor_user_id' => $job->data['user_id'],
            'payload' => json_encode($job->data, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]) === 1;
    }
}
