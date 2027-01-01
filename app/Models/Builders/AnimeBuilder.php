<?php

namespace App\Models\Builders;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Anime>
 */
class AnimeBuilder extends Builder
{
    /** Collected files with a plot plus the MAL synopsis. */
    private const string DESCRIPTION_SOURCES = <<<'SQL'
        coalesce((select ukrainian + wikipedia + ann from anime_source_counts where anime_source_counts.anime_id = animes.id), 0)
        + case when nullif(trim(animes.synopsis), '') is null then 0 else 1 end
        SQL;

    /**
     * Anime that can get a new episode: a movie needs several parts or an episode it already has.
     */
    public function acceptingEpisodes(): self
    {
        return $this->where(static fn (self $query) => $query
            ->where('animes.type', '!=', AnimeTypeEnum::MOVIE)
            ->orWhere('animes.episode_count', '>', 1)
            ->orWhere(static fn (self $movie) => $movie->withAddedEpisodes()));
    }

    /**
     * Anime with only basic data: MAL has not filled it yet.
     */
    public function awaitingMal(): self
    {
        return $this->where('animes.mal_id', '>', 0)->whereNull('animes.last_synced_at');
    }

    /**
     * Imported anime whose sources for a description were not looked for yet and are not put off.
     */
    public function awaitingSources(): self
    {
        return $this->whereNotNull('mal_id')->whereNotNull('last_synced_at')->whereNull('sources_collected_at')
            ->where('sources_deferred', false);
    }

    /**
     * Filter by genre slugs (lowercased mal_title) or IDs.
     *
     * @param  string[]|int[]  $genres
     */
    public function byGenres(array $genres): self
    {
        if (! $genres) {
            return $this;
        }

        $column = is_string($genres[0]) ? 'genres.mal_title' : 'genres.id';

        return $this->whereHas(
            'genres',
            fn (Builder $sub) => $sub->whereIn($column, is_string($genres[0])
                ? array_map(fn ($g): string => ucfirst(strtolower((string) $g)), $genres)
                : $genres),
        );
    }

    public function byMinScore(float $minScore): self
    {
        return $this->where('score', '>=', $minScore);
    }

    public function byPeriod(?SeasonOfYearEnum $season, ?int $year): self
    {
        if (! $season && ! $year) {
            return $this;
        }

        return $this->where(function (self $query) use ($season, $year): void {
            $query->whereHas('seasons', fn (Builder $seasons) => $seasons
                ->when($season, fn (Builder $q) => $q->where('season_of_year', $season))
                ->when($year, fn (Builder $q) => $q->where('year', $year)));

            if (! $season) {
                $query->orWhere(fn (self $anime): self => $anime->byYearRange($year, $year));
            }
        });
    }

    /**
     * @param  array<int, AnimeStatusEnum>|AnimeStatusEnum  $statuses
     */
    public function byStatus(array|AnimeStatusEnum $statuses): self
    {
        $statuses = is_array($statuses) ? $statuses : [$statuses];

        return $this->when($statuses, fn (self $q) => $q->whereIn('status', $statuses));
    }

    /**
     * Filter by theme slugs (lowercased mal_title) or IDs.
     *
     * @param  string[]|int[]  $themes
     */
    public function byThemes(array $themes): self
    {
        if (! $themes) {
            return $this;
        }

        $column = is_string($themes[0]) ? 'themes.mal_title' : 'themes.id';

        return $this->whereHas(
            'themes',
            fn (Builder $sub) => $sub->whereIn($column, is_string($themes[0])
                ? array_map(fn ($t): string => ucfirst(strtolower((string) $t)), $themes)
                : $themes),
        );
    }

    /**
     * @param  array<int, AnimeTypeEnum>|AnimeTypeEnum  $types
     */
    public function byType(array|AnimeTypeEnum $types): self
    {
        $types = is_array($types) ? $types : [$types];

        return $this->when($types, fn (self $q) => $q->whereIn('type', $types));
    }

    public function byYearRange(?int $from = null, ?int $to = null): self
    {
        return $this
            ->when($from, fn (self $query) => $query->where('aired_from', '>=', "{$from}-01-01"))
            ->when($to, fn (self $query) => $query->where('aired_from', '<', ($to + 1) . '-01-01'));
    }

    public function needingSync(): self
    {
        return $this->where('sync_priority', '>', 0)->orderByDesc('sync_priority');
    }

    /**
     * Put anime with exactly this title, in any language, before the ones that only contain it.
     */
    public function orderByExactTitle(string $title): self
    {
        $pattern = $this->likeLiteral($title);

        return $this->orderByRaw(<<<'SQL'
            case when animes.title like ? escape '!' or exists (
                select 1 from anime_titles where anime_titles.anime_id = animes.id and anime_titles.title like ? escape '!'
            ) then 0 else 1 end
            SQL, [$pattern, $pattern]);
    }

    /**
     * Order by popularity. MAL stores it as a rank where 1 is the most popular, so "desc" sorts ranks ascending.
     */
    public function orderByPopularity(string $direction = 'desc'): self
    {
        return $this->orderByRaw('animes.popularity is null')
            ->orderBy('animes.popularity', $direction === 'desc' ? 'asc' : 'desc');
    }

    /**
     * What to work on first: anime on air now, then the most popular ones, then the newest records.
     */
    public function orderByWorkPriority(): self
    {
        return $this->orderByRaw('case when animes.status = ? then 0 else 1 end', [AnimeStatusEnum::AIRING->value])
            ->orderByPopularity()
            ->orderByDesc('animes.id');
    }

    public function relatedPlaceholders(): self
    {
        return $this->where('type', AnimeTypeEnum::UNKNOWN)
            ->whereNull('synopsis')
            ->whereNull('source_image_url')
            ->whereNull('episode_count')
            ->whereIn('animes.id', $this->getConnection()->table('related_anime')->select('related_anime_id'))
            ->doesntHave('titles')
            ->doesntHave('episodes')
            ->doesntHave('characters');
    }

    public function search(string $search): self
    {
        return $this->where('title', 'like', "%{$search}%");
    }

    /**
     * Search the main title and all titles in any language.
     */
    public function searchAnyTitle(string $search): self
    {
        $pattern = '%' . $this->likeLiteral($search) . '%';

        return $this->where(fn (self $query): self => $query
            ->whereRaw("animes.title like ? escape '!'", [$pattern])
            ->orWhereHas('titles', fn (Builder $titles) => $titles->whereRaw("anime_titles.title like ? escape '!'", [$pattern])));
    }

    public function searchTitleOrMalId(string $search): self
    {
        return $this->where(fn (self $query): self => $query
            ->searchAnyTitle($search)
            ->orWhereRaw("animes.mal_id like ? escape '!'", ['%' . $this->likeLiteral($search) . '%']));
    }

    public function whereDescriptionSourcesAtLeast(int $count): self
    {
        return $this->whereRaw('(' . self::DESCRIPTION_SOURCES . ') >= ?', [$count]);
    }

    /**
     * Deleted episodes count too: the episode table can show them.
     */
    public function withAddedEpisodes(): self
    {
        return $this->whereHas('episodes', static fn (Builder $episodes) => $episodes->withTrashed());
    }

    /**
     * Anime with at least one AniDB ID. It can still be shared: see Anime::importableAniDbId().
     */
    public function withAniDbId(): self
    {
        return $this->whereHas('externalIds', fn (Builder $ids) => $ids->where('site', AnimeExternalSiteEnum::AniDb));
    }

    public function withCatalogIssue(CatalogIssueEnum $issue): self
    {
        if ($issue === CatalogIssueEnum::Placeholder) {
            return $this->awaitingMal();
        }

        if ($issue === CatalogIssueEnum::FailedSync) {
            return $this->where('failed_sync_count', '>', 0);
        }

        // Only active cards awaiting MAL are excluded, even when the outer query includes trashed rows.
        $this->whereNot(fn (self $anime) => $anime->awaitingMal()->whereNull('animes.deleted_at'));

        return match ($issue) {
            CatalogIssueEnum::Poster => $this->whereRaw("nullif(trim(source_image_url), '') is null")
                ->whereDoesntHave('media', fn (Builder $media) => $media->where('collection_name', 'main_poster')),
            CatalogIssueEnum::Synopsis => $this->whereRaw("nullif(trim(synopsis), '') is null"),
            CatalogIssueEnum::Translation => $this->whereRaw("nullif(trim(synopsis), '') is not null")
                ->whereRaw("nullif(trim(synopsis_uk), '') is null"),
            CatalogIssueEnum::UkrainianTitle => $this->whereDoesntHave('titles', fn (Builder $titles) => $titles
                ->where('language', 'uk')->whereRaw("nullif(trim(title), '') is not null")),
            CatalogIssueEnum::Genres => $this->doesntHave('genres'),
            CatalogIssueEnum::Episodes => $this->where('type', '!=', AnimeTypeEnum::MOVIE)
                ->whereIn('status', [AnimeStatusEnum::AIRING, AnimeStatusEnum::FINISHED])
                ->doesntHave('episodes'),
            CatalogIssueEnum::Characters => $this->doesntHave('characters'),
        };
    }

    /**
     * Add the description_sources_total attribute.
     */
    public function withDescriptionSourceTotal(): self
    {
        if ($this->getQuery()->columns === null) {
            $this->select('animes.*');
        }

        return $this->selectRaw('(' . self::DESCRIPTION_SOURCES . ') as description_sources_total');
    }

    /**
     * Exclude empty records created only because another anime links to them.
     */
    public function withoutPlaceholders(): self
    {
        return $this->whereNotIn('animes.id', Anime::query()->relatedPlaceholders()->select('animes.id'));
    }

    /**
     * Titles are written with different apostrophes, so any of them matches any single character.
     */
    private function likeLiteral(string $search): string
    {
        $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);

        return str_replace(["'", '’', 'ʼ', '`', '‘'], '_', $literal);
    }
}
