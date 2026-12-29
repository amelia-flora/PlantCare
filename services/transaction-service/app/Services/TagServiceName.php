<?php

namespace App\Services;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/** Menambahkan nama service & node ke setiap baris log. */
class TagServiceName
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(function (LogRecord $record) {
            $record->extra['service'] = config('app.name');
            $record->extra['node'] = config('plantcare.node');

            return $record;
        });
    }
}
