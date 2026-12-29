<?php

namespace App\Console\Commands;

use App\Services\DomainEventHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SimulateSagaFailure extends Command
{
    protected $signature = 'saga:simulate {mode : on atau off}';

    protected $description = 'Untuk demo: membuat worker gagal memproses care.completed, sehingga Saga melakukan rollback';

    public function handle(): int
    {
        if ($this->argument('mode') === 'on') {
            Cache::put(DomainEventHandler::FAILURE_FLAG, true, now()->addMinutes(10));
            $this->warn('Simulasi gagal AKTIF (mati sendiri setelah 10 menit). Rollback terjadi sekitar 20 detik setelah tandai selesai.');
        } else {
            Cache::forget(DomainEventHandler::FAILURE_FLAG);
            $this->info('Simulasi gagal dimatikan.');
        }

        return self::SUCCESS;
    }
}
