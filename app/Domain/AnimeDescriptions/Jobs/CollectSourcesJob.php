<?php

namespace App\Domain\AnimeDescriptions\Jobs;

use App\Domain\AnimeDescriptions\Sources\SourceCollector;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DebounceFor;

/**
 * Runs once for a series of imports: five minutes after the last one, or after half an hour of continuous importing.
 */
#[DebounceFor(300, maxWait: 1800)]
class CollectSourcesJob implements ShouldQueue
{
    use Queueable;

    public int $backoff = 300;
    public int $timeout = 600;
    public int $tries = 2;

    public function handle(SourceCollector $collector): void
    {
        // Collected Ukrainian data does not fit into the default limit.
        ini_set('memory_limit', '1G');

        if ($collector->collect()) {
            self::dispatch();
        }
    }
}
