<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Models\Anime;
use App\Services\UkrainianData\Wikipedia\WikipediaService;
use Illuminate\Console\Command;

class FetchWikipediaCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Collect introductions and plots from Wikipedia for the anime in the database into JSON files';
    protected $signature = 'uk-data:wiki
                            {--id=* : Collect only these anime (MAL ID)}
                            {--limit= : Maximum anime to save}
                            {--refresh : Download articles again even when they are saved}';

    public function handle(WikipediaService $service): int
    {
        $ids = array_values(array_filter($this->option('id'), is_string(...)));
        $limit = $this->option('limit');

        if (array_any($ids, static fn (string $id): bool => ! ctype_digit($id))) {
            return $this->reject('--id must be a MAL ID.');
        }

        if ($limit !== null && (! ctype_digit($limit) || (int) $limit < 1)) {
            return $this->reject('--limit must be a positive integer.');
        }

        $this->disableMemoryHogs();

        $result = $service->fetch(
            Anime::query()->whereNotNull('mal_id')->orderBy('mal_id')->pluck('title', 'mal_id')->all(),
            array_map(intval(...), $ids),
            $limit === null ? null : (int) $limit,
            (bool) $this->option('refresh'),
            fn (int $malId, string $title, array $articles) => $this->line("  [mal-{$malId}] {$title}: " . implode(', ', array_map(static fn (array $article): string => "{$article['language']} {$article['relation']}", $articles))),
        );

        $this->info("wikipedia: {$result['saved']} anime saved, {$result['downloaded']} articles downloaded, " . count($result['errors']) . ' failed. See storage/app/uk-data/wiki');

        foreach ($result['errors'] as $error) {
            $this->warn("  {$error}");
        }

        if ($result['stopped'] !== null) {
            $this->error("  {$result['stopped']}. The next run will continue.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function reject(string $message): int
    {
        $this->error($message);

        return self::INVALID;
    }
}
