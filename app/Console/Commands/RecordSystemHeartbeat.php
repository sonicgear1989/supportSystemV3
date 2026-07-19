<?php

namespace App\Console\Commands;

use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RecordSystemHeartbeat extends Command
{
    protected $signature = 'system:heartbeat';

    protected $description = 'Record scheduler liveness and enqueue a queue-worker heartbeat';

    public function handle(): int
    {
        Cache::put('health:scheduler-heartbeat', now()->toIso8601String(), now()->addMinutes(10));
        RecordQueueHeartbeat::dispatch();

        return self::SUCCESS;
    }
}
