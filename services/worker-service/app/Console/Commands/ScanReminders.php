<?php

namespace App\Console\Commands;

use App\Jobs\SendCareReminder;
use App\Services\ServiceUnavailable;
use App\Services\TransactionApi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Pemindai pengingat, dijalankan schedule:work setiap menit. */
class ScanReminders extends Command
{
    protected $signature = 'reminders:scan';

    protected $description = 'Memindai jadwal Jatuh Hari Ini & Terlambat, lalu mengirim event reminder.due';

    public function handle(TransactionApi $api): int
    {
        Context::add('correlation_id', 'scan-'.Str::uuid());

        try {
            // Percobaan ulang dengan exponential backoff: 2, 5, lalu 10 detik.
            $schedules = retry([2000, 5000, 10000], fn () => iterator_to_array($api->dueSchedules(), false));
        } catch (ServiceUnavailable $e) {
            Log::warning('reminders.scan_failed', ['error' => $e->getMessage()]);
            $this->error('Semua node transaksi tidak tersedia, dicoba lagi menit berikutnya.');

            return self::FAILURE;
        }

        $sent = 0;
        foreach (array_chunk($schedules, 200) as $chunk) {
            $prefs = DB::table('notification_preferences')
                ->whereIn('user_id', array_column($chunk, 'user_id'))->get()->keyBy('user_id');
            $keys = array_map(SendCareReminder::dedupKey(...), $chunk);
            $existing = array_flip(DB::table('notifications')->whereIn('dedup_key', $keys)->pluck('dedup_key')->all());

            foreach ($chunk as $i => $schedule) {
                $pref = $prefs[$schedule['user_id']] ?? null;
                $enabled = $pref === null || $pref->enable_in_app;
                if (! $enabled || isset($existing[$keys[$i]]) || now()->format('H:i:s') < ($pref->remind_hour ?? '07:00:00')) {
                    continue;
                }
                SendCareReminder::dispatch($schedule, Context::get('correlation_id'));
                $sent++;
            }
        }
        $this->info(count($schedules)." jadwal perlu perawatan, {$sent} pengingat baru dikirim ke antrean.");

        return self::SUCCESS;
    }
}
