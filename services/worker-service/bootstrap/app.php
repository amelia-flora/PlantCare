<?php

use App\Http\Middleware\CorrelationIdMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Paling luar: setiap request & respons membawa X-Correlation-ID dan X-Served-By.
        $middleware->prepend(CorrelationIdMiddleware::class);
        // Hanya gateway di mesin yang sama yang boleh mengisi X-Forwarded-For.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Service ini murni API: semua galat dibalas JSON dengan bentuk yang sama.
        $exceptions->render(function (Throwable $e) {
            [$status, $message, $extra] = match (true) {
                $e instanceof ValidationException => [422, $e->validator->errors()->first(), ['errors' => $e->errors()]],
                $e instanceof AuthenticationException => [401, 'Sesi tidak valid atau sudah berakhir. Silakan masuk kembali.', []],
                $e instanceof ModelNotFoundException => [404, 'Data tidak ditemukan.', []],
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(),
                    match (true) {
                        $e->getStatusCode() === 404 => 'Data tidak ditemukan.',
                        $e->getStatusCode() === 429 => 'Terlalu banyak percobaan. Coba lagi sebentar.',
                        $e->getMessage() !== '' => $e->getMessage(),
                        default => 'Permintaan tidak dapat diproses.',
                    },
                    [],
                ],
                default => [500, 'Terjadi kesalahan di server.', config('app.debug') ? ['error' => $e->getMessage()] : []],
            };

            if ($status >= 500) {
                Log::error('request.error', ['error' => $e->getMessage(), 'class' => $e::class]);
            }

            return response()->json(['success' => false, 'message' => $message] + $extra, $status);
        });
    })->create();
