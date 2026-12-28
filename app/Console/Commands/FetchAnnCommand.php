<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Models\Anime;
use App\Services\UkrainianData\AnimeNewsNetwork\AnnService;
use Illuminate\Console\Command;

class FetchAnnCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Collect plots and facts from the Anime News Network encyclopedia for the anime in the database into JSON files';
    protected $signature = 'uk-data:ann
                            {--id=* : Collect only these anime (MAL ID)}
                            {--refresh : Download entries again even when they are saved}';

    public function handle(AnnService $service): int
    {
        $ids = array_values(array_filter($this->option('id'), is_string(...)));

        if (array_any($ids, static fn (string $id): bool => ! ctype_digit($id))) {
            $this->error('--id must be a MAL ID.');

            return self::INVALID;
        }

        $this->disableMemoryHogs();

        $result = $service->fetch(
            Anime::query()->whereNotNull('mal_id')->orderBy('mal_id')->pluck('title', 'mal_id')->all(),
            array_map(intval(...), $ids),
            (bool) $this->option('refresh'),
        );

        $this->info("ann: {$result['saved']} anime saved, {$result['downloaded']} entries downloaded, " . count($result['errors']) . ' failed. See storage/app/uk-data/ann');

        foreach ($result['errors'] as $error) {
            $this->warn("  {$error}");
        }

        if ($result['stopped'] !== null) {
            $this->error("  {$result['stopped']}. The next run will continue.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
