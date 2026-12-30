<?php

namespace App\Domain\AnimeImport\Queries;

use App\Domain\AnimeImport\OfflineCatalog\OfflineCatalogReader;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;

/**
 * Anime waiting for MAL data. Scores are not stored in the database, so the order comes from the catalog file.
 */
class CompletionQueue
{
    public const int MAX_FAILURES = 3;
    private const float GOOD_SCORE = 7.0;

    public function __construct(private readonly OfflineCatalogReader $reader) {}

    /**
     * @param int|null $maxId Highest anime ID to take
     * @return list<int> MAL IDs: well rated anime first, the best at the top, then the rest in the order they were added
     */
    public function malIds(string $catalogPath, ?int $maxId = null, ?int $limit = null): array
    {
        $scores = $hentai = [];
        foreach ($this->reader->read($catalogPath) as $entry) {
            if (is_string($entry)) {
                continue;
            }

            foreach ($entry->malIds as $malId) {
                if ($entry->isHentai) {
                    $hentai[$malId] = true;
                } elseif ($entry->score >= self::GOOD_SCORE) {
                    $scores[$malId] = $entry->score;
                }
            }
        }

        // The sort is stable, so equal scores keep the order of IDs.
        return array_values(Anime::query()
            ->awaitingMal()
            ->where('failed_sync_count', '<', self::MAX_FAILURES)
            ->where(fn (Builder $query) => $query->whereNull('rating')->orWhere('rating', '!=', AnimeRatingEnum::Rx))
            ->when($maxId !== null, fn (Builder $query) => $query->where('id', '<=', $maxId))
            ->orderBy('id')
            ->pluck('mal_id')
            ->map(static fn (mixed $malId): int => (int) $malId)
            ->reject(static fn (int $malId): bool => isset($hentai[$malId]))
            ->sortByDesc(static fn (int $malId): float => $scores[$malId] ?? 0.0)
            ->take($limit ?? PHP_INT_MAX)
            ->all());
    }
}
