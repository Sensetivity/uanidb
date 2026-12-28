<?php

namespace App\Services\AnimeImport\Actions;

use App\Models\Anime;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportAnimeBatchAction
{
    public function __construct(
        private readonly ImportAnimeAction $importAnime,
        private readonly int $rateLimitDelay,
    ) {}

    /**
     * @param array<int> $malIds
     * @return list<Anime>
     */
    public function handle(array $malIds, bool $forceUpdate = false): array
    {
        $results = [];

        foreach ($malIds as $malId) {
            try {
                $result = $this->importAnime->handle($malId, $forceUpdate);
                if ($result) {
                    $results[] = $result;
                }
            } catch (Throwable $e) {
                Log::warning("Import failed for MAL ID {$malId}", [
                    'exception' => $e->getMessage(),
                ]);

                continue;
            }

            sleep($this->rateLimitDelay);
        }

        return $results;
    }
}
