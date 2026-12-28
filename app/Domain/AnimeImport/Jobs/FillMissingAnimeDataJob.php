<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Domain\AnimeImport\Jobs\Middleware\JikanRateLimitMiddleware;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FillMissingAnimeDataJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $backoff = 30;
    public int $maxExceptions = 3;
    public int $timeout = 600;
    public int $tries = 5;

    public function __construct(
        private readonly int $animeId,
        private readonly CatalogIssueEnum $issue,
    ) {
        $this->onQueue(ImportQueueEnum::Imports->queue());
    }

    public function handle(AnimeImportService $service): void
    {
        $anime = Anime::query()->find($this->animeId);
        $this->runWithImportLog($anime, function (ImportLog $log) use ($anime, $service): void {
            if (! $anime) {
                $log->markAsFailed('Картку аніме видалено.');
            } elseif (! $service->fillMissingData($anime, $this->issue)) {
                $log->markAsFailed('MAL не повернув потрібних даних. Картку залишено без змін.');
            }
        });
    }

    /** @return list<JikanRateLimitMiddleware> */
    public function middleware(): array
    {
        return [new JikanRateLimitMiddleware()];
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return match ($this->issue) {
            CatalogIssueEnum::Episodes => ImportJobTypeEnum::ImportEpisodes,
            CatalogIssueEnum::Characters => ImportJobTypeEnum::ImportCharactersStaff,
            default => ImportJobTypeEnum::ImportAnime,
        };
    }
}
