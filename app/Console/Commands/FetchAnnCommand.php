<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\CollectsAnimeFacts;
use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Services\UkrainianData\AnimeNewsNetwork\AnnService;
use Illuminate\Console\Command;

class FetchAnnCommand extends Command
{
    use CollectsAnimeFacts;
    use DisablesMemoryHogs;

    protected $description = 'Collect plots and facts from the Anime News Network encyclopedia for the anime in the database into JSON files';
    protected $signature = 'uk-data:ann
                            {--id=* : Collect only these anime (MAL ID)}
                            {--refresh : Download entries again even when they are saved}';

    public function handle(AnnService $service): int
    {
        $ids = $this->malIds();

        if ($ids === null) {
            return $this->reject('--id must be a MAL ID.');
        }

        $this->disableMemoryHogs();
        $this->raiseMemoryLimit();

        $result = $service->fetch($this->animeTitles(), $ids, (bool) $this->option('refresh'));

        return $this->showFacts('ann', 'entries', 'ann', $result);
    }
}
