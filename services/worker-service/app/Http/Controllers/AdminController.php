<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Khusus role admin: log audit dan Dead Letter Queue. */
class AdminController
{
    public function auditLogs(Request $request)
    {
        $rows = DB::table('audit_logs')
            ->when($request->query('correlation_id'), fn ($q, $cid) => $q->where('correlation_id', (string) $cid))
            ->orderByDesc('id')->limit(100)->get()
            ->each(fn ($row) => $row->payload = json_decode($row->payload));

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function dlq()
    {
        $rows = DB::connection('broker')->table('failed_jobs')->orderByDesc('id')->limit(100)->get()->map(fn ($job) => [
            'uuid' => $job->uuid,
            'queue' => $job->queue,
            'event' => json_decode($job->payload)->displayName ?? null,
            'error' => strtok($job->exception, "\n"),
            'failed_at' => $job->failed_at,
        ]);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function retry(string $uuid)
    {
        abort_unless(DB::connection('broker')->table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return response()->json(['success' => true, 'message' => 'Job dikembalikan ke antrean.']);
    }
}
