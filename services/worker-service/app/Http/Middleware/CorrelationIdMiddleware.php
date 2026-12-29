<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membuat atau meneruskan X-Correlation-ID. Nilainya disimpan di Context Laravel,
 * sehingga otomatis ikut ke setiap baris log dan ke payload job di antrean.
 */
class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $cid = (string) $request->header('X-Correlation-ID');
        if (! preg_match('/^[A-Za-z0-9._-]{8,64}$/', $cid)) {
            $cid = (string) Str::uuid();
        }
        Context::add('correlation_id', $cid);

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $cid);
        $response->headers->set('X-Served-By', config('plantcare.node'));

        if (! $request->is('api/health')) {
            Log::info('http.request', [
                'method' => $request->method(),
                'path' => '/'.$request->path(),
                'status' => $response->getStatusCode(),
                'ms' => round((microtime(true) - $start) * 1000),
            ]);
        }

        return $response;
    }
}
