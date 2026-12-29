<?php

namespace App\Services;

use App\Jobs\HandleDomainEvent;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Transactional outbox. Data bisnis (db_transaction) dan antrean (db_broker) adalah dua database
 * berbeda, jadi tidak bisa di-commit bersama. Event dicatat dulu dalam transaksi yang sama dengan
 * data bisnis, lalu dikirim setelah commit. Bila broker sedang mati, relay() mengirimnya belakangan.
 */
class Outbox
{
    /** Panggil di dalam DB::transaction(). */
    public function record(string $event, string $eventId, array $data): void
    {
        $row = OutboxEvent::create([
            'event' => $event,
            'event_id' => $eventId,
            'correlation_id' => (string) (Context::get('correlation_id') ?? Str::uuid()),
            'data' => $data,
        ]);
        DB::afterCommit(function () use ($row) {
            try {
                $this->publish($row);
            } catch (Throwable $e) {
                Log::error('outbox.publish_failed', ['event' => $row->event, 'error' => $e->getMessage()]);
            }
        });
    }

    /** Mengirim event yang tertunda. Dipanggil berkala oleh queue worker service ini. */
    public function relay(): void
    {
        OutboxEvent::whereNull('published_at')->where('created_at', '<=', now()->subSeconds(5))
            ->orderBy('id')->limit(50)->get()->each(fn (OutboxEvent $row) => $this->publish($row));
    }

    private function publish(OutboxEvent $row): void
    {
        // Bisa terkirim dua kali bila proses mati tepat di sini; penerima menolak event_id ganda.
        HandleDomainEvent::dispatch($row->event, $row->event_id, $row->correlation_id, $row->data)
            ->onQueue('transactions');
        $row->update(['published_at' => now()]);
        Log::info('event.published', ['event' => $row->event, 'event_id' => $row->event_id]);
    }
}
