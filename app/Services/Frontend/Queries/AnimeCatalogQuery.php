<?php

namespace App\Services\Frontend\Queries;

use App\Domain\Catalog\Dto\AnimeFilterDto;
use App\Models\Anime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class AnimeCatalogQuery
{
    /** @return LengthAwarePaginator<int, Anime> */
    public function paginate(AnimeFilterDto $filters, int $perPage = 24): LengthAwarePaginator
    {
        return Anime::query()
            ->when($filters->search, fn ($q, $search) => $q->search($search))
            ->when($filters->types, fn ($q, $types) => $q->byType($types))
            ->when($filters->statuses, fn ($q, $statuses) => $q->byStatus($statuses))
            ->when($filters->genres, fn ($q, $genres) => $q->byGenres($genres))
            ->when($filters->themes, fn ($q, $themes) => $q->byThemes($themes))
            ->when(
                $filters->yearFrom || $filters->yearTo,
                fn ($q) => $q->byYearRange($filters->yearFrom, $filters->yearTo),
            )
            ->when($filters->minScore, fn ($q, $score) => $q->byMinScore($score))
            ->with(['genres', 'studios', 'media'])
            ->when(
                $filters->sort->column() === 'popularity',
                fn ($q) => $q->orderByPopularity($filters->sort->direction()),
                fn ($q) => $q->orderBy($filters->sort->column(), $filters->sort->direction()),
            )
            ->orderBy('id')
            ->paginate($perPage);
    }
}
