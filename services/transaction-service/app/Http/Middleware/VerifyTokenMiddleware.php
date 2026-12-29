<?php

namespace App\Http\Middleware;

use App\Services\ServiceClient;
use App\Services\ServiceUnavailable;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Memverifikasi token secara sinkron ke Auth Service.
 *
 * Bila Auth Service mati, identitas yang pernah terverifikasi dalam 5 menit terakhir
 * masih diterima (memilih Availability daripada Consistency). Akibatnya token yang baru
 * saja dicabut bisa bertahan paling lama 5 menit, hanya selama Auth Service mati.
 */
class VerifyTokenMiddleware
{
    private const STALE_SECONDS = 300;

    public function __construct(private ServiceClient $client) {}

    public function handle(Request $request, Closure $next, ?string $role = null)
    {
        $token = $request->bearerToken() ?: throw new AuthenticationException;
        $cacheKey = 'identity:'.hash('sha256', $token);

        try {
            $response = $this->client->get(
                'auth-service',
                config('plantcare.auth_url').'/api/auth/verify',
                ['Authorization' => 'Bearer '.$token],
            );
            if (! $response->successful()) {
                Cache::forget($cacheKey);
                throw new AuthenticationException;
            }
            $user = $response->json('data');
            Cache::put($cacheKey, $user, self::STALE_SECONDS);
        } catch (ServiceUnavailable $e) {
            $user = Cache::get($cacheKey);
            abort_if($user === null, 503, 'Layanan autentikasi sedang tidak tersedia. Coba lagi sebentar.');
            Log::warning('auth.stale_identity_used', ['user_id' => $user['id'], 'reason' => $e->getMessage()]);
        }

        abort_if($role !== null && $user['role'] !== $role, 403, 'Halaman ini khusus admin.');

        $request->attributes->set('user_id', (int) $user['id']);
        $request->attributes->set('role', $user['role']);

        return $next($request);
    }
}
