<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Models\Anime;
use Throwable;

class ImportTopAnimeAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly ImportAnimeBatchAction $batch,
        private readonly int $rateLimitDelay,
    ) {}

    /** @return list<Anime> */
    public function handle(string $type = 'all', int $pages = 1, bool $forceUpdate = false): array
    {
        try {
            $malIds = collect();

            for ($page = 1; $page <= $pages; $page++) {
                $pageResults = $this->apiClient->getTopAnime($type, $page);
                if (empty($pageResults)) {
                    break;
                }

                foreach ($pageResults as $item) {
                    $malIds->push($item->malId);
                }

                if ($page < $pages) {
                    sleep($this->rateLimitDelay);
                }
            }

            return $this->batch->handle($malIds->all(), $forceUpdate);
        } catch (Throwable $e) {
            throw AnimeImportServiceException::wrap('Failed to import top anime', $e);
        }
    }
}
