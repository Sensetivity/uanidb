<?php

namespace App\Domain\AnimeImport\Queries;

use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;

/**
 * Anime waiting for MAL data, in the same order as in the quality center.
 */
class CompletionQueue
{
    public const int MAX_FAILURES = 3;

    /**
     * @param int|null $maxId Highest anime ID to take
     * @return list<int> MAL IDs
     */
    public function malIds(?int $maxId = null): array
    {
        return array_values(Anime::query()
            ->awaitingMal()
            ->where('failed_sync_count', '<', self::MAX_FAILURES)
            ->where(fn (Builder $query) => $query->whereNull('rating')->orWhere('rating', '!=', AnimeRatingEnum::Rx))
            ->when($maxId !== null, fn (Builder $query) => $query->where('id', '<=', $maxId))
            ->orderByWorkPriority()
            ->pluck('mal_id')
            ->map(static fn (mixed $malId): int => (int) $malId)
            ->all());
    }
}
