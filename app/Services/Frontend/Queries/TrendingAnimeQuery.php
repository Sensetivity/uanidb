<?php

namespace App\Services\Frontend\Queries;

use App\Models\Anime;
use Illuminate\Database\Eloquent\Collection;

final class TrendingAnimeQuery
{
    /** @return Collection<int, Anime> */
    public function get(int $limit = 12): Collection
    {
        return Anime::query()
            ->whereNotNull('score')
            ->orderByPopularity()
            ->orderBy('id')
            ->with(['genres', 'studios', 'media'])
            ->limit($limit)
            ->get();
    }
}
