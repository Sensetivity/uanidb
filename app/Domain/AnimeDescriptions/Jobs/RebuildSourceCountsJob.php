<?php

namespace App\Domain\AnimeDescriptions\Jobs;

use App\Domain\AnimeDescriptions\Sources\SourceCounter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RebuildSourceCountsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 300;
    public int $uniqueFor = 300;

    public function handle(SourceCounter $counter): void
    {
        $counter->rebuild();
    }
}
