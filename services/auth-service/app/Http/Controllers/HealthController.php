<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    public function __invoke()
    {
        try {
            DB::table('users')->limit(1)->get(['id']);
            $up = true;
        } catch (Throwable) {
            $up = false;
        }

        return response()->json([
            'success' => $up,
            'service' => config('app.name'),
            'node' => config('plantcare.node'),
            'checks' => ['database' => $up ? 'up' : 'down'],
        ], $up ? 200 : 503);
    }
}
