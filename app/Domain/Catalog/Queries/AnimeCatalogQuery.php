<?php

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Dto\AnimeFilterDto;
use App\Domain\Catalog\Enums\AnimeSortEnum;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

final class AnimeCatalogQuery
{
    /** @return LengthAwarePaginator<int, Anime> */
    public function paginate(AnimeFilterDto $filters, int $perPage = 24): LengthAwarePaginator
    {
        $query = Anime::query()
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
            ->orderBy('animes.id');

        if (! $filters->hasFilters() && $filters->sort === AnimeSortEnum::Popularity && $perPage > 0) {
            return $this->paginateByPopularity($query, $perPage);
        }

        return $query->paginate($perPage);
    }

    /**
     * Sort only index entries for the default catalog, then hydrate the page in the same statement.
     *
     * @return LengthAwarePaginator<int, Anime>
     */
    private function paginateByPopularity(AnimeBuilder $query, int $perPage): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();
        $total = $query->count();
        $ids = (clone $query)->select('animes.id as page_id')->forPage($page, $perPage);
        $items = $total
            ? $query->joinSub($ids, 'page', 'page.page_id', '=', 'animes.id')->get(['animes.*'])
            : $query->getModel()->newCollection();

        return new Paginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }
}
