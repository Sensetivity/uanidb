<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Models\ImportLog;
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

    public function handle(ImportAnimeTitlesAction $importTitles): void
    {
        $anime = Anime::query()->find($this->animeId);

        $this->runWithImportLog($anime, function (ImportLog $importLog) use ($importTitles): void {
            if (! $anime = $this->resolveAnimeOrSkip($this->animeId, $importLog)) {
                return;
            }

            if ($problem = $anime->aniDbProblem()) {
                Log::warning("ImportAniDbTitlesJob: Anime \"{$anime->title}\" has no AniDB ID of its own, skipping.");
                $importLog->markAsFailed("{$problem}.");

                return;
            }

            Log::info("ImportAniDbTitlesJob: Starting for \"{$anime->title}\" (AniDB ID: {$anime->importableAniDbId()}).");

            $count = $importTitles->handle($anime, $this->force);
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
