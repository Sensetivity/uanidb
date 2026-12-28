<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Domain\Catalog\Seasons\SeasonPeriod;
use App\Models\Anime;
use Throwable;

class ImportSeasonalAnimeAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly ImportAnimeAction $importAnime,
        private readonly AnimeSeasonLinker $seasonLinker,
        private readonly int $rateLimitDelay,
    ) {}

    /** @return iterable<Anime> */
    public function handle(int $year, string $season, ?int $pages = null, bool $forceUpdate = false): iterable
    {
        $seasonEnum = SeasonOfYearEnum::fromString($season);
        if (! $seasonEnum || ($pages !== null && $pages < 1)) {
            throw new AnimeImportServiceException('Invalid season or page limit.');
        }

        $seen = [];
        $failed = [];
        $target = null;

        try {
            for ($page = 1; $pages === null || $page <= $pages; $page++) {
                $pageResults = $this->apiClient->getSeasonalAnime($year, $season, $page);
                if (empty($pageResults)) {
                    break;
                }

                $target ??= $this->seasonLinker->resolve(new SeasonPeriod($year, $seasonEnum));
                $before = count($seen);
                foreach ($pageResults as $item) {
                    if (isset($seen[$item->malId])) {
                        continue;
                    }

                    $seen[$item->malId] = true;
                    try {
                        $anime = $this->importAnime->handle($item->malId, $forceUpdate, $target);
                    } catch (AnimeImportServiceException) {
                        $anime = null;
                    }

                    if ($anime) {
                        yield $anime;
                    } else {
                        $failed[] = $item->malId;
                    }

                    if ($anime?->wasRecentlyCreated || $forceUpdate || ! $anime) {
                        sleep($this->rateLimitDelay);
                    }
                }

                if (count($seen) === $before) {
                    throw new AnimeImportServiceException("Season page {$page} repeated previously returned entries.");
                }
            }
        } catch (Throwable $e) {
            throw AnimeImportServiceException::wrap('Failed to import seasonal anime', $e);
        }

        if ($failed) {
            throw new AnimeImportServiceException('Failed MAL IDs: ' . implode(', ', $failed));
        }
    }
}
