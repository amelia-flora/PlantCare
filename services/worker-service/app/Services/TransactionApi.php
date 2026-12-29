<?php

namespace App\Services;

/** Mengambil data dari transaction-service lewat REST, berpindah node bila ada yang mati. */
class TransactionApi
{
    public function __construct(private ServiceClient $client) {}

    /** Semua jadwal yang jatuh tempo hari ini atau terlambat, halaman demi halaman. */
    public function dueSchedules(): iterable
    {
        $after = 0;
        do {
            $page = $this->get('/api/internal/schedules/due', ['after' => $after]);
            yield from $page['data'];
            $after = $page['next_after'];
        } while ($after !== null);
    }

    private function get(string $path, array $query): array
    {
        $last = null;
        foreach (config('plantcare.transaction_nodes') as $i => $node) {
            try {
                $response = $this->client->get(
                    'transaction-node-'.($i + 1), $node.$path, ['X-Internal-Key' => config('plantcare.internal_key')], $query,
                );
                if ($response->successful()) {
                    return $response->json();
                }
                $last = new ServiceUnavailable("Node {$node} menolak permintaan ({$response->status()}).");
            } catch (ServiceUnavailable $e) {
                $last = $e;
            }
        }
        throw $last ?? new ServiceUnavailable('TRANSACTION_NODES kosong.');
    }
}
