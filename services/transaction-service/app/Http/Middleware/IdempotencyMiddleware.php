<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Permintaan dengan Idempotency-Key yang sama hanya diproses sekali; pengulangannya mendapat
 * respons pertama. Primary key di MySQL menjamin ini berlaku lintas node.
 */
class IdempotencyMiddleware
{
    private const LOCK_SECONDS = 60;

    public function handle(Request $request, Closure $next)
    {
        $header = (string) $request->header('Idempotency-Key');
        abort_unless(preg_match('/^[A-Za-z0-9._-]{8,100}$/', $header), 400, 'Header Idempotency-Key wajib diisi.');

        $endpoint = $request->method().' /'.$request->path();
        $key = hash('sha256', $request->attributes->get('user_id').'|'.$endpoint.'|'.$header);
        $table = fn () => DB::table('idempotency_keys')->where('idempotency_key', $key);
        $fingerprint = hash('sha256', $request->getContent());

        // Kunci yang tertinggal karena node mati di tengah proses boleh diambil lagi.
        $table()->whereNull('response_code')->where('created_at', '<', now()->subSeconds(self::LOCK_SECONDS))->delete();

        $claimed = DB::table('idempotency_keys')->insertOrIgnore([
            'idempotency_key' => $key, 'endpoint' => $endpoint, 'request_hash' => $fingerprint, 'created_at' => now(),
        ]);
        if (! $claimed) {
            $saved = $table()->first();
            abort_if($saved && $saved->request_hash !== $fingerprint, 422, 'Idempotency-Key ini sudah dipakai untuk data lain.');
            abort_if(! $saved || $saved->response_code === null, 409, 'Permintaan yang sama masih diproses.');

            return response($saved->response_body, $saved->response_code)
                ->header('Content-Type', 'application/json')
                ->header('X-Idempotent-Replayed', 'true');
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $table()->delete();
            throw $e;
        }

        // Kegagalan tidak disimpan, agar pengguna dapat mencoba lagi dengan kunci yang sama.
        if ($response->isSuccessful()) {
            $table()->update(['response_code' => $response->getStatusCode(), 'response_body' => $response->getContent()]);
        } else {
            $table()->delete();
        }

        return $response;
    }
}
