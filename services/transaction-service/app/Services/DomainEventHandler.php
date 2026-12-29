<?php

namespace App\Services;

use App\Jobs\HandleDomainEvent;
use App\Models\CareHistory;
use App\Models\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Ujung kedua Saga: menerima jawaban worker-service di antrean transactions-callback. */
class DomainEventHandler
{
    public function handle(HandleDomainEvent $job): void
    {
        $status = match ($job->event) {
            'care.confirmed' => 'confirmed',
            'care.failed' => 'failed',
        };

        DB::transaction(function () use ($job, $status) {
            // Hanya 'pending' yang boleh berubah, sehingga event ganda atau terlambat tidak berefek.
            $history = CareHistory::where('event_id', $job->eventId)
                ->where('saga_status', 'pending')->lockForUpdate()->first();
            if (! $history) {
                Log::info('saga.ignored', ['event' => $job->event, 'event_id' => $job->eventId]);

                return;
            }
            $history->update(['saga_status' => $status]);

            if ($status === 'failed') {
                Schedule::where('last_event_id', $job->eventId)->lockForUpdate()->first()?->restorePrevious();
            }
            Log::info('saga.'.$status, ['event_id' => $job->eventId, 'history_id' => $history->id]);
        });
    }

    public function failed(HandleDomainEvent $job, ?Throwable $e): void
    {
        Log::error('saga.callback_dead', ['event' => $job->event, 'event_id' => $job->eventId, 'error' => $e?->getMessage()]);
    }
}
