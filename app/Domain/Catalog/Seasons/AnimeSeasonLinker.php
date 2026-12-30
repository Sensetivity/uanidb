<?php

namespace App\Domain\Catalog\Seasons;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use App\Models\Season;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnimeSeasonLinker
{
    /**
     * Anime often starts a few days before the season it belongs to.
     */
    private const int EARLY_START_DAYS = 14;

    /**
     * Link an anime to a season whose MAL list contains it.
     *
     * @param bool $premiereIsNew Whether the premiere was set by the same import and may still be corrected
     */
    public function attachListed(Anime $anime, Season $season, bool $premiereIsNew): void
    {
        $anime->seasons()->syncWithoutDetaching([$season->id]);

        $premiere = $this->premiereOf($this->linkedSeasons($anime));
        if (! $premiere) {
            $this->syncPremiere($anime);
        } elseif (
            $premiereIsNew
            && SeasonPeriod::fromSeason($premiere)->index() + 1 === SeasonPeriod::fromSeason($season)->index()
            && $this->startsShortlyBefore($anime, SeasonPeriod::fromSeason($season))
        ) {
            $this->setPremiere($anime, $season);
        }

        $this->extendContinuing($anime);
    }

    /**
     * Link the seasons in which the anime kept airing after its premiere.
     *
     * @param bool $fillGaps Also add seasons missing between existing links
     * @return int Number of added links
     */
    public function extendContinuing(Anime $anime, bool $fillGaps = false): int
    {
        $seasons = $this->linkedSeasons($anime);
        $premiere = $this->premiereOf($seasons);
        $last = $this->lastAiringPeriod($anime);
        if (! $premiere || ! $last) {
            return 0;
        }

        $linked = $seasons->map(fn (Season $season): int => SeasonPeriod::fromSeason($season)->index());
        $first = $fillGaps ? SeasonPeriod::fromSeason($premiere)->index() : (int) $linked->max();

        $missing = [];
        for ($index = $first + 1; $index <= $last->index(); $index++) {
            if (! $linked->contains($index)) {
                $missing[] = $this->resolve(SeasonPeriod::fromIndex($index))->id;
            }
        }

        $anime->seasons()->syncWithoutDetaching($missing);

        return count($missing);
    }

    public function markCurrent(): Season
    {
        $current = $this->resolve(SeasonPeriod::fromDate(now()));

        Season::withTrashed()->whereKeyNot($current->id)->where('is_current', true)->update(['is_current' => false]);
        $current->update(['is_current' => true]);

        return $current;
    }

    /**
     * Update the current season and the links of airing anime, or of the whole catalog.
     *
     * @return array{current: string, links: int, premieres: int, seasons: int} The current season and the number of added rows
     */
    public function refresh(bool $all = false): array
    {
        return DB::transaction(function () use ($all): array {
            $before = $this->totals();
            $current = $this->markCurrent();

            Anime::query()
                ->whereNotNull('aired_from')
                ->unless($all, fn ($query) => $query->where('status', AnimeStatusEnum::AIRING))
                ->eachById(function (Anime $anime) use ($all): void {
                    $this->syncPremiere($anime);
                    $this->extendContinuing($anime, fillGaps: $all);
                });

            $after = $this->totals();

            return [
                'current' => $current->name,
                'links' => $after['links'] - $before['links'],
                'premieres' => $after['premieres'] - $before['premieres'],
                'seasons' => $after['seasons'] - $before['seasons'],
            ];
        });
    }

    /**
     * Find or create a season. A season deleted by an admin is reused and stays deleted.
     */
    public function resolve(SeasonPeriod $period): Season
    {
        return Season::withTrashed()->firstOrCreate(
            ['year' => $period->year, 'season_of_year' => $period->season],
            ['start_date' => $period->startDate(), 'end_date' => $period->endDate(), 'is_current' => false],
        );
    }

    /**
     * Make the season the only premiere. An earlier premiere is unlinked: nothing airs before it starts.
     */
    public function setPremiere(Anime $anime, Season $season): void
    {
        DB::transaction(function () use ($anime, $season): void {
            $previous = $this->premiereOf($this->linkedSeasons($anime));

            if ($previous && ! $previous->is($season)) {
                if (SeasonPeriod::fromSeason($previous)->index() < SeasonPeriod::fromSeason($season)->index()) {
                    $anime->seasons()->detach($previous->id);
                } else {
                    $anime->seasons()->updateExistingPivot($previous->id, ['is_premiere' => false]);
                }
            }

            $anime->seasons()->syncWithoutDetaching([$season->id => ['is_premiere' => true]]);
        });
    }

    /**
     * Set the premiere from MAL or, without it, from the start date.
     * A known premiere changes only while the anime has not aired yet.
     *
     * @param bool $replaceKnown Whether the known premiere is only a guess, for example from the catalog file
     */
    public function syncPremiere(Anime $anime, ?SeasonPeriod $malPremiere = null, bool $replaceKnown = false): void
    {
        $seasons = $this->linkedSeasons($anime);
        $current = $this->premiereOf($seasons);
        if ($current && ! $replaceKnown && ! $this->wasUpcoming($anime)) {
            return;
        }

        $premiere = $malPremiere ?? $this->premiereFromStartDate($anime, $seasons);
        if (! $premiere || ($current && SeasonPeriod::fromSeason($current)->index() === $premiere->index())) {
            return;
        }

        DB::transaction(function () use ($anime, $current, $premiere): void {
            if ($current) {
                $anime->seasons()->detach($current->id);
            }

            $this->setPremiere($anime, $this->resolve($premiere));
        });
    }

    private function lastAiringPeriod(Anime $anime): ?SeasonPeriod
    {
        if (! in_array($anime->type, [AnimeTypeEnum::TV, AnimeTypeEnum::ONA], true)) {
            return null;
        }

        $end = match ($anime->status) {
            AnimeStatusEnum::AIRING => now(),
            AnimeStatusEnum::FINISHED => $anime->aired_to?->min(now()),
            default => null,
        };

        return $end ? SeasonPeriod::fromDate($end) : null;
    }

    /** @return Collection<int, Season> */
    private function linkedSeasons(Anime $anime): Collection
    {
        return $anime->seasons()->withTrashed()->get()->toBase();
    }

    /** @param Collection<int, Season> $seasons */
    private function premiereFromStartDate(Anime $anime, Collection $seasons): ?SeasonPeriod
    {
        if (! $anime->aired_from) {
            return null;
        }

        $period = SeasonPeriod::fromDate($anime->aired_from);
        $next = SeasonPeriod::fromIndex($period->index() + 1);
        $earliest = $seasons->min(fn (Season $season): int => SeasonPeriod::fromSeason($season)->index());

        return $earliest === $next->index() && $this->startsShortlyBefore($anime, $next) ? $next : $period;
    }

    /** @param Collection<int, Season> $seasons */
    private function premiereOf(Collection $seasons): ?Season
    {
        return $seasons->first(fn (Season $season): bool => (bool) $season->getRelationValue('pivot')->getAttribute('is_premiere'));
    }

    private function startsShortlyBefore(Anime $anime, SeasonPeriod $period): bool
    {
        if (! $anime->aired_from) {
            return false;
        }

        $days = CarbonImmutable::parse($anime->aired_from->toDateString())->diffInDays($period->startDate());

        return $days > 0 && $days <= self::EARLY_START_DAYS;
    }

    /** @return array{links: int, premieres: int, seasons: int} */
    private function totals(): array
    {
        return [
            'links' => DB::table('anime_season')->count(),
            'premieres' => DB::table('anime_season')->where('is_premiere', true)->count(),
            'seasons' => Season::withTrashed()->count(),
        ];
    }

    /**
     * Whether the anime was still unaired before the last save, which may have been this import.
     */
    private function wasUpcoming(Anime $anime): bool
    {
        $status = $anime->getPrevious()['status'] ?? $anime->getRawOriginal('status');

        return (int) $status === AnimeStatusEnum::NOT_YET_AIRED->value;
    }
}
