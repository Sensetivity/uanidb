<?php

namespace App\Domain\AnimeImport\Queries;

use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;

/**
 * Anime waiting for MAL data, in the same order as in the quality center.
 */
class CompletionQueue
{
    private const int MAX_FAILURES = 3;

    public function query(): AnimeBuilder
    {
        return Anime::query()
            ->awaitingMal()
            ->where('failed_sync_count', '<', self::MAX_FAILURES)
            ->where(fn (AnimeBuilder $query) => $query->whereNull('rating')->orWhere('rating', '!=', AnimeRatingEnum::Rx))
            ->orderByWorkPriority();
    }
}
