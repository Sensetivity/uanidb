<?php

namespace App\Console\Commands\Descriptions;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\AnimeDescriptions\Sources\SourceCounter;
use Illuminate\Console\Command;

class IndexDescriptionSourcesCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Count the collected files that describe the plot of each anime';
    protected $signature = 'descriptions:index';

    public function handle(SourceCounter $counter): int
    {
        $this->disableMemoryHogs();
        $this->line((string) json_encode(['counted' => $counter->rebuild()]));

        return self::SUCCESS;
    }
}
