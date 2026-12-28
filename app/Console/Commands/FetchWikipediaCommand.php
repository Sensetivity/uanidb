<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\CollectsAnimeFacts;
use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Services\UkrainianData\Wikipedia\WikipediaService;
use Illuminate\Console\Command;

class FetchWikipediaCommand extends Command
{
    use CollectsAnimeFacts;
    use DisablesMemoryHogs;

    protected $description = 'Collect introductions and plots from Wikipedia for the anime in the database into JSON files';
    protected $signature = 'uk-data:wiki
                            {--id=* : Collect only these anime (MAL ID)}
                            {--limit= : Maximum anime to save}
                            {--refresh : Download articles again even when they are saved}';

    public function handle(WikipediaService $service): int
    {
        $ids = $this->malIds();
        $limit = $this->option('limit');

        if ($ids === null) {
            return $this->reject('--id must be a MAL ID.');
        }

        if ($limit !== null && (! ctype_digit($limit) || (int) $limit < 1)) {
            return $this->reject('--limit must be a positive integer.');
        }

        $this->disableMemoryHogs();
        $this->raiseMemoryLimit();

        $result = $service->fetch(
            $this->animeTitles(),
            $ids,
            $limit === null ? null : (int) $limit,
            (bool) $this->option('refresh'),
            fn (int $malId, string $title, array $articles) => $this->line("  [mal-{$malId}] {$title}: " . implode(', ', array_map(static fn (array $article): string => "{$article['language']} {$article['relation']}", $articles))),
        );

        return $this->showFacts('wikipedia', 'articles', 'wiki', $result);
    }
}
