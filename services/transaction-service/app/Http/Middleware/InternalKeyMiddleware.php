<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Untuk endpoint antar-service. Gateway juga menolak /api/internal dari luar. */
class InternalKeyMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $expected = (string) config('plantcare.internal_key');
        abort_unless(
            $expected !== '' && hash_equals($expected, (string) $request->header('X-Internal-Key')),
            403,
            'Akses khusus antar-service.',
        );

        return $next($request);
    }
}
