<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;

/** Panggilan HTTP sinkron antar-service: timeout 3 detik, circuit breaker, dan correlation ID. */
class ServiceClient
{
    public function __construct(private CircuitBreaker $breaker) {}

    public function get(string $service, string $url, array $headers = [], array $query = []): Response
    {
        if (! $this->breaker->allows($service)) {
            throw new ServiceUnavailable("Circuit breaker {$service} sedang OPEN.");
        }

        try {
            $response = Http::timeout(3)->connectTimeout(1)->acceptJson()
                ->withHeaders($headers + ['X-Correlation-ID' => (string) Context::get('correlation_id')])
                ->get($url, $query);
        } catch (ConnectionException $e) {
            $this->breaker->failure($service);
            throw new ServiceUnavailable("{$service} tidak dapat dihubungi: {$e->getMessage()}", 0, $e);
        }

        if ($response->serverError()) {
            $this->breaker->failure($service);
            throw new ServiceUnavailable("{$service} membalas status {$response->status()}.");
        }
        $this->breaker->success($service);

        return $response;
    }
}
