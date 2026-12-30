<?php

namespace App\Domain\AnimeDescriptions\Franchise;

use App\Domain\AnimeDescriptions\Enums\ContinuationEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use App\Models\AnimeDescription;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * MAL may link two anime from one side only, so every link is followed in both directions.
 */
class FranchiseFinder
{
    public function continuation(Anime $anime): ContinuationEnum
    {
        return match (true) {
            $this->previous([$anime->id]) !== [] => ContinuationEnum::Sequel,
            $anime->last_synced_at !== null => ContinuationEnum::First,
            default => ContinuationEnum::Unknown,
        };
    }

    /**
     * All other anime connected with this one, directly or through others.
     *
     * @return list<int>
     */
    public function ids(Anime $anime): array
    {
        return $this->walk($anime->id, fn (array $ids): array => $this->neighbours($ids));
    }

    /**
     * @param Collection<int, AnimeDescription> $descriptions
     *
     * @return Collection<int, AnimeDescription>
     */
    public function order(Collection $descriptions): Collection
    {
        return $descriptions->sortBy([
            static fn (AnimeDescription $a, AnimeDescription $b): int => ($a->anime->aired_from === null) <=> ($b->anime->aired_from === null),
            static fn (AnimeDescription $a, AnimeDescription $b): int => $a->anime->aired_from <=> $b->anime->aired_from,
            static fn (AnimeDescription $a, AnimeDescription $b): int => $a->id <=> $b->id,
        ])->values();
    }

    /**
     * All earlier parts, the oldest first.
     *
     * @return Collection<int, Anime>
     */
    public function previousParts(Anime $anime): Collection
    {
        $ids = $this->walk($anime->id, fn (array $ids): array => $this->previous($ids));

        return Anime::query()->whereKey($ids)->orderByRaw('aired_from is null')->orderBy('aired_from')->get();
    }

    /**
     * @return list<string>
     */
    public function previousTitles(Anime $anime): array
    {
        return array_values($this->previousParts($anime)->pluck('title')->all());
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function neighbours(array $ids): array
    {
        $links = DB::table('related_anime')
            ->whereNotIn('relation_type', [AnimeRelationEnum::OTHER->value, AnimeRelationEnum::CHARACTER_STORY->value])
            ->where(static fn ($query) => $query->whereIn('anime_id', $ids)->orWhereIn('related_anime_id', $ids))
            ->get(['anime_id', 'related_anime_id']);

        return array_values($links->pluck('anime_id')->merge($links->pluck('related_anime_id'))->map(intval(...))->unique()->all());
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function previous(array $ids): array
    {
        $prequels = DB::table('related_anime')->whereIn('anime_id', $ids)->where('relation_type', AnimeRelationEnum::PREQUEL->value)->pluck('related_anime_id');
        $continued = DB::table('related_anime')->whereIn('related_anime_id', $ids)->where('relation_type', AnimeRelationEnum::SEQUEL->value)->pluck('anime_id');

        return array_values($prequels->merge($continued)->map(intval(...))->unique()->all());
    }

    /**
     * One query per level, not per anime.
     *
     * @param callable(list<int>): list<int> $next
     *
     * @return list<int>
     */
    private function walk(int $start, callable $next): array
    {
        $found = [$start];
        $level = [$start];

        while ($level !== []) {
            $level = array_values(array_diff($next($level), $found));
            $found = [...$found, ...$level];
        }

        return array_slice($found, 1);
    }
}
