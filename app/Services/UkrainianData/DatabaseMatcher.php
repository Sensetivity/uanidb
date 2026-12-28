<?php

namespace App\Services\UkrainianData;

use App\Models\Anime;
use App\Services\UkrainianData\Dto\AnimeEntry;
use App\Services\UkrainianData\Support\TextNormalizer;
use App\Services\UkrainianData\Support\TypeComparison;

/**
 * Finds missing MAL IDs in the local database. The database is only read.
 */
class DatabaseMatcher
{
    /**
     * @param list<AnimeEntry> $entries
     *
     * @return list<AnimeEntry>
     */
    public function match(array $entries): array
    {
        $index = $this->index();
        $taken = array_filter(array_map(static fn (AnimeEntry $entry): ?int => $entry->malId, $entries));
        $candidates = [];
        $claims = [];

        foreach ($entries as $position => $entry) {
            if ($entry->malId === null) {
                $candidates[$position] = $this->candidates($entry, $index);

                foreach ($candidates[$position] as $malId) {
                    $claims[$malId][] = $position;
                }
            }
        }

        $renamed = [];

        foreach ($candidates as $position => $malIds) {
            $entry = $entries[$position];

            if (count($malIds) === 1 && ! in_array($malIds[0], $taken, true) && count($claims[$malIds[0]]) === 1) {
                $renamed[$entry->key] = "mal-{$malIds[0]}";
                $entry->key = "mal-{$malIds[0]}";
                $entry->malId = $malIds[0];
                $entry->malIdSource = 'database';

                continue;
            }

            foreach ($malIds as $malId) {
                $rivals = array_diff($claims[$malId], [$position]);
                $keys = $rivals !== [] && ! in_array($malId, $taken, true)
                    ? array_map(static fn (int $rival): string => $entries[$rival]->key, $rivals)
                    : ["mal-{$malId}"];

                foreach (array_diff($keys, array_column($entry->possibleMatches, 'key')) as $key) {
                    $entry->possibleMatches[] = ['key' => $key, 'reason' => 'database_candidate'];
                }
            }
        }

        foreach ($entries as $entry) {
            $entry->possibleMatches = array_map(
                static fn (array $match): array => ['key' => $renamed[$match['key']] ?? $match['key'], 'reason' => $match['reason']],
                $entry->possibleMatches,
            );
        }

        return $entries;
    }

    /**
     * @param array<string, array<int, Anime>> $index
     *
     * @return list<int>
     */
    private function candidates(AnimeEntry $entry, array $index): array
    {
        $found = [];

        foreach ($entry->titlesOriginal as $title) {
            foreach ($index[$entry->season . '|' . TextNormalizer::titleKey($title)] ?? [] as $malId => $anime) {
                $isSameYear = $entry->year !== null && $anime->aired_from?->year === $entry->year;

                if ($isSameYear && ! TypeComparison::contradicts($entry->type, max($entry->episodesTotal ?? 0, count($entry->episodes)), $anime->type, $anime->episode_count)) {
                    $found[$malId] = $malId;
                }
            }
        }

        sort($found);

        return $found;
    }

    /**
     * @return array<string, array<int, Anime>> Anime by season with title key, then by MAL ID
     */
    private function index(): array
    {
        $index = [];

        $animes = Anime::query()
            ->select(['id', 'mal_id', 'title', 'type', 'aired_from', 'episode_count'])
            ->whereNotNull('mal_id')
            ->with('titles:id,anime_id,title')
            ->get();

        foreach ($animes as $anime) {
            foreach ([$anime->title, ...$anime->titles->pluck('title')] as $title) {
                $index[(TextNormalizer::seasonIn($title) ?? 1) . '|' . TextNormalizer::titleKey($title)][$anime->mal_id] = $anime;
            }
        }

        return $index;
    }
}
