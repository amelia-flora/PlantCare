<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Circuit Breaker dengan state di db_broker.circuit_breakers, jadi dipakai bersama semua node.
 *
 * CLOSED    : panggilan normal; gagal berturut-turut sebanyak THRESHOLD -> OPEN
 * OPEN      : langsung ditolak selama COOLDOWN detik
 * HALF_OPEN : satu panggilan percobaan; sukses -> CLOSED, gagal -> OPEN lagi
 */
class CircuitBreaker
{
    private const THRESHOLD = 3;

    private const COOLDOWN = 10;

    public function allows(string $service): bool
    {
        return $this->guard(function () use ($service) {
            $row = $this->table()->where('service_name', $service)->first();
            if (! $row || $row->state === 'CLOSED') {
                return true;
            }
            // UPDATE bersyarat: hanya satu proses yang berhasil mengambil jatah percobaan.
            // changed_at ikut diperbarui, sehingga percobaan yang macet bisa diambil alih.
            $claimed = $this->table()->where('service_name', $service)
                ->whereIn('state', ['OPEN', 'HALF_OPEN'])
                ->where('changed_at', '<=', now()->subSeconds(self::COOLDOWN))
                ->update(['state' => 'HALF_OPEN', 'changed_at' => now()]);

            return $claimed === 1;
        }, true);
    }

    public function success(string $service): void
    {
        $this->guard(function () use ($service) {
            $changed = $this->table()->where('service_name', $service)
                ->where(fn ($q) => $q->where('state', '!=', 'CLOSED')->orWhere('failure_count', '>', 0))
                ->update(['state' => 'CLOSED', 'failure_count' => 0, 'changed_at' => now()]);
            if ($changed) {
                Log::info('circuit.closed', ['target' => $service]);
            }
        });
    }

    public function failure(string $service): void
    {
        $this->guard(function () use ($service) {
            $this->table()->insertOrIgnore([
                'service_name' => $service, 'state' => 'CLOSED', 'failure_count' => 0, 'changed_at' => now(),
            ]);
            $this->table()->where('service_name', $service)->increment('failure_count');
            $opened = $this->table()->where('service_name', $service)
                ->where(fn ($q) => $q->where('state', 'HALF_OPEN')
                    ->orWhere(fn ($q) => $q->where('state', 'CLOSED')->where('failure_count', '>=', self::THRESHOLD)))
                ->update(['state' => 'OPEN', 'changed_at' => now()]);
            if ($opened) {
                Log::warning('circuit.opened', ['target' => $service]);
            }
        });
    }

    private function table()
    {
        return DB::connection('broker')->table('circuit_breakers');
    }

    /** Broker yang mati tidak boleh ikut mematikan panggilan antar-service. */
    private function guard(callable $fn, mixed $fallback = null): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('circuit.store_unavailable', ['error' => $e->getMessage()]);

            return $fallback;
        }
    }
}
