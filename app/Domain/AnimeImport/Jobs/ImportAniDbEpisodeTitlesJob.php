<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Actions\ImportEpisodeTitleAction;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ImportAniDbEpisodeTitlesJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $timeout = 600;

    /** @param list<int>|null $episodeIds Limit the import to these episodes. */
    public function __construct(
        private readonly int $animeId,
        private readonly bool $force = false,
        private readonly ?array $episodeIds = null,
    ) {
        $this->onQueue(ImportQueueEnum::Translations->queue());
    }

    public function handle(ImportEpisodeTitleAction $importTitles): void
    {
        $anime = Anime::query()->find($this->animeId);

        $this->runWithImportLog($anime, function (ImportLog $importLog) use ($importTitles): void {
            if (! $anime = $this->resolveAnimeOrSkip($this->animeId, $importLog)) {
                return;
            }

            if ($anime->importableAniDbId() === null) {
                Log::warning("ImportAniDbEpisodeTitlesJob: Anime \"{$anime->title}\" has no AniDB ID of its own, skipping.");

                return;
            }

            Log::info("ImportAniDbEpisodeTitlesJob: Starting for \"{$anime->title}\" (AniDB ID: {$anime->importableAniDbId()}).");
            $count = $importTitles->forAnime($anime, $this->force, $this->episodeIds);

            Log::info("ImportAniDbEpisodeTitlesJob: Completed — imported {$count} episode title(s) for \"{$anime->title}\".");
        });
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportAniDbEpisodeTitles;
    }
}
