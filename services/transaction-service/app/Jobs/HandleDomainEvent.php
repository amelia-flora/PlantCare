<?php

namespace App\Jobs;

use App\Services\DomainEventHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Amplop event antar-service (care.completed, care.confirmed, dan seterusnya).
 *
 * Kelas ini ada di transaction-service DAN worker-service dengan nama yang sama,
 * karena Laravel menyimpan nama kelas di payload. Isi penanganannya berbeda:
 * tiap service punya App\Services\DomainEventHandler sendiri.
 */
class HandleDomainEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 4; // 1 percobaan awal + 3 ulangan sesuai $backoff

    public array $backoff = [2, 5, 10];

    public int $timeout = 30;

    public function __construct(
        public string $event,
        public string $eventId,
        public string $correlationId,
        public array $data,
    ) {}

    public function handle(DomainEventHandler $handler): void
    {
        $handler->handle($this);
    }

    public function failed(?Throwable $e): void
    {
        app(DomainEventHandler::class)->failed($this, $e);
    }

    public function displayName(): string
    {
        return $this->event;
    }
}
