<?php

namespace App\Console\Commands\Descriptions;

use App\Console\Commands\Descriptions\Concerns\AnswersWithJson;
use App\Domain\AnimeDescriptions\Actions\StartDescriptionAction;
use Illuminate\Console\Command;

class StartDescriptionCommand extends Command
{
    use AnswersWithJson;

    protected $description = 'Write the task for one anime and mark it as being worked on';
    protected $signature = 'descriptions:start {batch : Batch number} {malId : MAL ID of the anime}';

    public function handle(StartDescriptionAction $start): int
    {
        return $this->answer(fn (): array => $start->handle($this->findDescription((int) $this->argument('batch'), (int) $this->argument('malId'))));
    }
}
