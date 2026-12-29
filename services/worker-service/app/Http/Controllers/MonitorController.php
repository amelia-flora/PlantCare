<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MonitorController
{
    public function __invoke()
    {
        $targets = ['auth-1' => config('plantcare.auth_url')];
        foreach (config('plantcare.transaction_nodes') as $i => $url) {
            $targets['node-'.($i + 1)] = $url;
        }
        $results = Http::pool(fn (Pool $pool) => array_map(
            fn ($name, $url) => $pool->as($name)->connectTimeout(1)->timeout(3)->get($url.'/api/health'),
            array_keys($targets),
            $targets,
        ));

        $nodes = [];
        foreach ($targets as $name => $url) {
            $result = $results[$name];
            $nodes[] = [
                'node' => $name,
                'url' => $url,
                'status' => $result instanceof Response && $result->successful() ? 'up' : 'down',
            ];
        }
        $nodes[] = ['node' => config('plantcare.node'), 'url' => null, 'status' => 'up'];

        $broker = DB::connection('broker');

        return response()->json(['success' => true, 'data' => [
            'nodes' => $nodes,
            'queue' => [
                'pending' => $broker->table('jobs')->count(),
                'per_queue' => $broker->table('jobs')->groupBy('queue')->selectRaw('queue, COUNT(*) AS total')->pluck('total', 'queue'),
                'failed' => $broker->table('failed_jobs')->count(),
            ],
            'circuit_breakers' => $broker->table('circuit_breakers')->get(['service_name', 'state', 'failure_count', 'changed_at']),
            'last_served_by' => $this->lastServedBy(),
            'checked_at' => now()->toIso8601String(),
        ]]);
    }

    /** Node transaksi terakhir yang melayani request, dibaca dari ujung log terpusat. */
    private function lastServedBy(): ?string
    {
        $file = @fopen(config('plantcare.cluster_log'), 'rb');
        if (! $file) {
            return null;
        }
        fseek($file, -min(65536, fstat($file)['size']), SEEK_END);
        $lines = explode("\n", (string) stream_get_contents($file));
        fclose($file);

        foreach (array_reverse($lines) as $line) {
            $entry = json_decode($line, true);
            if (($entry['message'] ?? '') === 'http.request' && str_starts_with($entry['extra']['node'] ?? '', 'node-')) {
                return $entry['extra']['node'];
            }
        }

        return null;
    }
}
