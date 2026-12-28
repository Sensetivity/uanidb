<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Services\TitleImport\TitleImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ImportAniDbTitlesJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public function __construct(
        private readonly int $animeId,
        private readonly bool $force = false,
    ) {
        $this->onQueue(ImportQueueEnum::Translations->queue());
    }

    public function handle(TitleImportService $service): void
    {
        $anime = Anime::query()->find($this->animeId);

        $this->runWithImportLog($anime, function (ImportLog $importLog) use ($service): void {
            if (! $anime = $this->resolveAnimeOrSkip($this->animeId, $importLog)) {
                return;
            }

            if (! $anime->anidb_id) {
                Log::warning("ImportAniDbTitlesJob: Anime \"{$anime->title}\" has no anidb_id, skipping.");
                $importLog->markAsFailed('У картці немає AniDB ID.');

                return;
            }

            Log::info("ImportAniDbTitlesJob: Starting for \"{$anime->title}\" (AniDB ID: {$anime->anidb_id}).");

            $count = $service->importAnime($anime, $this->force);
            if ($count === 0 && ! $anime->titles()->where('language', 'uk')->where('title', '!=', '')->exists()) {
                $importLog->markAsFailed('В AniDB не знайдено української назви.');

                return;
            }

            Log::info("ImportAniDbTitlesJob: Completed — imported {$count} title(s) for \"{$anime->title}\".");
        });
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportAniDbTitles;
    }
}
