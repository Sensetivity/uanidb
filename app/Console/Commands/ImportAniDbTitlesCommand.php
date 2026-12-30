<?php

namespace App\Console\Commands;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Models\Anime;
use Illuminate\Console\Command;

class ImportAniDbTitlesCommand extends Command
{
    protected $description = 'Import Ukrainian anime titles from AniDB title dump';
    protected $signature = 'anidb:import-titles
                            {malId? : MAL ID of a specific anime}
                            {--all : Import titles for all anime with an AniDB ID}
                            {--force : Overwrite existing Ukrainian titles}';

    public function handle(ImportAnimeTitlesAction $importTitles): int
    {
        $malId = $this->argument('malId');
        $all = $this->option('all');
        $force = $this->option('force');

        if (!$malId && !$all) {
            $this->error('Provide a malId argument or use --all flag.');

            return self::FAILURE;
        }

        if ($malId) {
            $anime = Anime::query()->where('mal_id', (int) $malId)->first();

            if (!$anime) {
                $this->error("Anime with MAL ID {$malId} not found.");

                return self::FAILURE;
            }

            if ($anime->importableAniDbId() === null) {
                $this->warn("Anime {$anime->title} has no AniDB ID of its own.");

                return self::FAILURE;
            }

            $count = $importTitles->handle($anime, $force);
            $this->info("Imported {$count} title(s) for: {$anime->title}");

            return self::SUCCESS;
        }

        $total = 0;
        $processed = 0;

        Anime::query()->withAniDbId()->with('externalIds')->chunk(100, function ($animes) use ($importTitles, $force, &$total, &$processed): void {
            foreach ($animes as $anime) {
                $count = $importTitles->handle($anime, $force);
                $total += $count;
                $processed++;

                if ($count > 0) {
                    $this->line("  [{$anime->mal_id}] {$anime->title}: +{$count} title(s)");
                }
            }
        });

        $this->info("Done. Processed {$processed} anime, imported {$total} title(s) total.");

        return self::SUCCESS;
    }
}
