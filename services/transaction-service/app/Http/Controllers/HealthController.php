<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    /** 200 bila MySQL dan antrean dapat dipakai, selain itu 503. */
    public function __invoke()
    {
        $checks = [];
        foreach (['database' => ['mysql', 'migrations'], 'queue' => ['broker', 'jobs']] as $name => [$connection, $table]) {
            try {
                DB::connection($connection)->table($table)->limit(1)->get();
                $checks[$name] = 'up';
            } catch (Throwable) {
                $checks[$name] = 'down';
            }
        }
        $healthy = ! in_array('down', $checks, true);

        return response()->json([
            'success' => $healthy,
            'service' => config('app.name'),
            'node' => config('plantcare.node'),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
