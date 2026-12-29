<?php

namespace App\Providers;

use App\Services\Outbox;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Queue worker service ini sekaligus mengirim ulang outbox yang tertunda
        // dan membersihkan kunci idempotensi berumur lebih dari sehari.
        Event::listen(Looping::class, function () {
            try {
                app(Outbox::class)->relay();
                DB::table('idempotency_keys')->where('created_at', '<', now()->subDay())->limit(100)->delete();
            } catch (Throwable $e) {
                Log::warning('outbox.relay_failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
