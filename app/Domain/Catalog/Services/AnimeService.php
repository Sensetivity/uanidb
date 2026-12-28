<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Dto\AnimeFilterDto;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\RankingCategoryEnum;
use App\Domain\Catalog\Queries\AnimeCatalogQuery;
use App\Domain\Catalog\Queries\TrendingAnimeQuery;
use App\Models\Anime;
use App\Models\Season;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class AnimeService
{
    public function __construct(
        private readonly AnimeCatalogQuery $catalog,
        private readonly TrendingAnimeQuery $trending,
    ) {}

    public function findBySlug(string $slug): Anime
    {
        /** @var Anime $anime */
        $anime = Anime::query()
            ->where('slug', $slug)
            ->with([
                'genres',
                'themes',
                'studios',
                'producers',
                'seasons',
                'titles',
                'media',
            ])
            ->firstOrFail();

        return $anime;
    }

    /**
     * @return LengthAwarePaginator<int, Anime>
     */
    public function getByFilters(AnimeFilterDto $filters, int $perPage = 24): LengthAwarePaginator
    {
        return $this->catalog->paginate($filters, $perPage);
    }

    /**
     * @return Collection<int, Anime>
     */
    public function getForSeason(Season $season, ?string $typeFilter = null): Collection
    {
        /** @var Collection<int, Anime> */
        return $season->animes()
            ->when($typeFilter && $typeFilter !== 'all', fn ($q) => $q->where('type', AnimeTypeEnum::fromString((string) $typeFilter)))
            ->with(['genres', 'studios', 'media'])
            ->orderByDesc('score')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Anime>
     */
    public function getTopByCategory(RankingCategoryEnum $category, int $perPage = 25): LengthAwarePaginator
    {
        $query = Anime::query()->with(['genres', 'studios', 'media']);

        return match ($category) {
            RankingCategoryEnum::Popular => $query->orderByPopularity()->paginate($perPage),
            RankingCategoryEnum::Movies => $query->byType(AnimeTypeEnum::MOVIE)->whereNotNull('score')->orderByDesc('score')->paginate($perPage),
            RankingCategoryEnum::Ova => $query->byType(AnimeTypeEnum::OVA)->whereNotNull('score')->orderByDesc('score')->paginate($perPage),
            RankingCategoryEnum::Top => $query->whereNotNull('score')->orderByDesc('score')->paginate($perPage),
        };
    }

    /**
     * @return Collection<int, Anime>
     */
    public function getTrending(int $limit = 12): Collection
    {
        return $this->trending->get($limit);
    }
}
