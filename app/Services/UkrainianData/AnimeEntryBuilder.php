<?php

namespace App\Services\UkrainianData;

use App\Enums\AnimeTypeEnum;
use App\Enums\DataWarningLevelEnum;
use App\Services\UkrainianData\Dto\AnimeEntry;
use App\Services\UkrainianData\Dto\AudioTrack;
use App\Services\UkrainianData\Dto\EpisodeTitle;
use App\Services\UkrainianData\Dto\RecordPart;
use App\Services\UkrainianData\Dto\RecordWarning;
use App\Services\UkrainianData\Dto\SubtitleTrack;
use App\Services\UkrainianData\Support\TextNormalizer;

/**
 * Turns groups of record parts into entries that keep every translation variant.
 */
class AnimeEntryBuilder
{
    /**
     * @param list<list<RecordPart>> $clusters
     * @param array<int, array<int, string>> $possible Reasons by cluster and matching cluster
     *
     * @return list<AnimeEntry>
     */
    public function build(array $clusters, array $possible): array
    {
        $keys = $this->keys($clusters);
        $entries = [];
        $clustersOf = [];

        foreach ($clusters as $index => $parts) {
            foreach ($parts as $part) {
                $clustersOf[$part->record->id][] = $index;
            }
        }

        foreach ($clusters as $index => $parts) {
            $matches = [];
            $ambiguous = [];

            foreach ($possible[$index] ?? [] as $other => $reason) {
                $matches[] = ['key' => $keys[$other], 'reason' => $reason];

                if ($reason === 'ambiguous') {
                    $ambiguous[] = "{$keys[$other]} ({$clusters[$other][0]->record->id})";
                }
            }

            usort($matches, static fn (array $first, array $second): int => strnatcmp($first['key'], $second['key']));
            sort($ambiguous, SORT_NATURAL);
            $entries[] = $this->entry($keys[$index], $parts, $matches, $this->warnings($parts, $ambiguous, $this->ignoredReferences($parts, $clustersOf)));
        }

        return $entries;
    }

    /**
     * @param list<bool|null> $values
     */
    private function combine(array $values): ?bool
    {
        return in_array(true, $values, true) ? true : (in_array(false, $values, true) ? false : null);
    }

    /**
     * @param list<RecordPart> $parts
     * @param list<array{key: string, reason: string}> $matches
     * @param list<RecordWarning> $warnings
     */
    private function entry(string $key, array $parts, array $matches, array $warnings): AnimeEntry
    {
        $malId = $this->mostFrequent(array_map(static fn (RecordPart $part): ?int => $part->malId, $parts));
        $stated = array_values(array_filter($parts, static fn (RecordPart $part): bool => ! $part->seasonAssumed));
        $exact = array_values(array_filter($parts, static fn (RecordPart $part): bool => ! $part->isShared));

        return new AnimeEntry(
            key: $key,
            malId: $malId,
            malIdSource: $malId === null ? null : 'record',
            anidbId: $this->mostFrequent(array_map(static fn (RecordPart $part): ?int => $part->anidbId, $parts)),
            imdbId: $this->mostFrequent(array_map(static fn (RecordPart $part): ?string => $part->record->imdbId, $parts)),
            type: $this->type($parts),
            year: $this->mostFrequent(array_map(static fn (RecordPart $part): ?int => $part->record->yearFrom, $exact)),
            season: $this->mostFrequent(array_map(static fn (RecordPart $part): int => $part->season, $stated)) ?? 1,
            seasonAssumed: $stated === [],
            titlesOriginal: array_column($this->variants($parts, static fn (RecordPart $part): array => $part->record->titlesOriginal), 'text'),
            titlesUk: $this->variants($parts, static fn (RecordPart $part): array => $part->record->titlesUk),
            descriptionsUk: $this->variants($parts, static fn (RecordPart $part): array => array_filter([$part->record->description])),
            episodesTotal: $this->mostFrequent(array_map(static fn (RecordPart $part): ?int => $part->episodesTotal, $parts), true),
            episodes: $this->episodes($parts),
            hasUkrainianDub: $this->combine(array_map(static fn (RecordPart $part): ?bool => $part->record->hasUkrainianDub, $parts)),
            hasUkrainianSubtitles: $this->combine(array_map(static fn (RecordPart $part): ?bool => $part->record->hasUkrainianSubtitles, $parts)),
            dubTeams: $this->teams($parts, static fn (RecordPart $part): array => array_filter($part->record->audio, static fn (AudioTrack $track): bool => $track->isUkrainianDub())),
            subtitleTeams: $this->teams($parts, static fn (RecordPart $part): array => array_filter($part->record->subtitles, static fn (SubtitleTrack $track): bool => $track->isUkrainianSubtitle())),
            releases: array_map($this->release(...), $parts),
            possibleMatches: $matches,
            warnings: $warnings,
        );
    }

    /**
     * @param list<RecordPart> $parts
     *
     * @return list<array{number: int, titles_uk: list<array{text: string, sources: list<string>}>}>
     */
    private function episodes(array $parts): array
    {
        $numbers = array_unique(array_merge(...array_map($this->numbers(...), $parts)));
        sort($numbers);

        return array_map(fn (int $number): array => [
            'number' => $number,
            'titles_uk' => $this->variants($parts, static fn (RecordPart $part): array => array_map(
                static fn (EpisodeTitle $episode): string => $episode->title,
                array_filter($part->episodes, static fn (EpisodeTitle $episode): bool => $episode->number === $number),
            )),
        ], $numbers);
    }

    /**
     * Some sources count episodes from the start of the season, others from the start of the series.
     *
     * @param list<RecordPart> $parts
     */
    private function hasNumberingConflict(array $parts): bool
    {
        $lists = array_filter(array_map($this->numbers(...), $parts));
        $fromStart = array_filter($lists, static fn (array $numbers): bool => min($numbers) <= 1);

        if ($fromStart === []) {
            return false;
        }

        $last = max(array_map(max(...), $fromStart));
        $total = max([0, ...array_map(static fn (RecordPart $part): int => $part->episodesTotal ?? 0, $parts)]);

        return array_any($lists, static fn (array $numbers): bool => min($numbers) > 1 && (($total > 0 && max($numbers) > $total) || min($numbers) - $last > 1));
    }

    /**
     * References of overrides that name an unknown record or lose to a MAL ID.
     *
     * @param list<RecordPart> $parts
     * @param array<string, list<int>> $clustersOf
     *
     * @return list<string>
     */
    private function ignoredReferences(array $parts, array $clustersOf): array
    {
        $ignored = [];

        foreach ($parts as $part) {
            $own = $clustersOf[$part->record->id];

            foreach ($part->sameAs as $id) {
                if (array_intersect($clustersOf[$id] ?? [], $own) === []) {
                    $ignored[] = "{$part->record->id} same_as {$id}";
                }
            }

            foreach ($part->notSameAs as $id) {
                if (! isset($clustersOf[$id]) || array_intersect($clustersOf[$id], $own) !== []) {
                    $ignored[] = "{$part->record->id} not_same_as {$id}";
                }
            }
        }

        return array_values(array_unique($ignored));
    }

    /**
     * @param list<RecordPart> $parts
     */
    private function key(array $parts): string
    {
        foreach (['mal' => 'malId', 'anidb' => 'anidbId'] as $prefix => $property) {
            if (($id = $this->mostFrequent(array_map(static fn (RecordPart $part): ?int => $part->{$property}, $parts))) !== null) {
                return "{$prefix}-{$id}";
            }
        }

        $imdbId = $this->mostFrequent(array_map(static fn (RecordPart $part): ?string => $part->record->imdbId, $parts));

        if ($imdbId !== null) {
            return "imdb-{$imdbId}-s{$parts[0]->season}";
        }

        return $parts[0]->record->id . ($parts[0]->isShared ? "-s{$parts[0]->season}" : '');
    }

    /**
     * @param list<list<RecordPart>> $clusters
     *
     * @return list<string>
     */
    private function keys(array $clusters): array
    {
        $keys = array_map($this->key(...), $clusters);
        $counts = array_count_values($keys);
        $unique = [];

        foreach ($clusters as $index => $parts) {
            $unique[] = $counts[$keys[$index]] > 1 ? "{$keys[$index]}-{$parts[0]->record->id}" : $keys[$index];
        }

        return $unique;
    }

    /**
     * @template T of int|string
     *
     * @param list<T|null> $values
     *
     * @return T|null
     */
    private function mostFrequent(array $values, bool $preferLargest = false): int|string|null
    {
        $values = array_values(array_filter($values, static fn (int|string|null $value): bool => $value !== null));

        if ($values === []) {
            return null;
        }

        $counts = array_count_values($values);
        usort($values, static fn (int|string $first, int|string $second): int => $counts[$second] <=> $counts[$first]
            ?: ($preferLargest ? $second <=> $first : $first <=> $second));

        return $values[0];
    }

    /**
     * @return list<int>
     */
    private function numbers(RecordPart $part): array
    {
        return array_map(static fn (EpisodeTitle $episode): int => $episode->number, $part->episodes);
    }

    /**
     * Uploaders sometimes link the first season on the page of the second one.
     *
     * @param list<RecordPart> $parts
     *
     * @return list<string>
     */
    private function recordsWithConflictingId(array $parts): array
    {
        $conflicting = [];

        foreach ($parts as $index => $first) {
            foreach (array_slice($parts, $index + 1) as $second) {
                $hasCommonId = ($first->malId !== null && $first->malId === $second->malId) || ($first->anidbId !== null && $first->anidbId === $second->anidbId);
                $isConfirmed = in_array($second->record->id, $first->sameAs, true) || in_array($first->record->id, $second->sameAs, true);
                $isOtherSeason = ! $first->seasonAssumed && ! $second->seasonAssumed && $first->season !== $second->season;

                if ($hasCommonId && ! $isConfirmed && ($isOtherSeason || ! $first->isPlausibleWith($second))) {
                    array_push($conflicting, $first->record->id, $second->record->id);
                }
            }
        }

        return array_values(array_unique($conflicting));
    }

    /**
     * Uploaders sometimes link the main series on the page of a spin-off.
     *
     * @param list<RecordPart> $parts
     *
     * @return list<string>
     */
    private function recordsWithOtherTitles(array $parts): array
    {
        $different = [];
        $connected = array_merge(...array_map(static fn (RecordPart $part): array => [...$part->sameAs, ...$part->record->linkedRecords], $parts));

        foreach ($parts as $index => $part) {
            $others = array_diff_key($parts, [$index => true]);
            $isConfirmed = in_array($part->record->id, $connected, true) || $part->sameAs !== [] || $part->record->linkedRecords !== [];
            $hasCommonTitle = array_any($others, static fn (RecordPart $other): bool => array_intersect($part->titleKeys, $other->titleKeys) !== []
                || array_intersect($part->ukrainianKeys, $other->ukrainianKeys) !== []);

            if ($others !== [] && ! $isConfirmed && ! $hasCommonTitle && ($part->malId ?? $part->anidbId) !== null) {
                $different[] = $part->record->id;
            }
        }

        return $different;
    }

    /**
     * @return array<string, mixed>
     */
    private function release(RecordPart $part): array
    {
        return [
            'record' => $part->record->id,
            'url' => $part->record->url,
            'episodes_available' => $part->record->episodesAvailable,
            'audio' => array_map(static fn (AudioTrack $track): array => $track->toArray(), $part->record->audio),
            'subtitles' => array_map(static fn (SubtitleTrack $track): array => $track->toArray(), $part->record->subtitles),
        ];
    }

    /**
     * @param list<RecordPart> $parts
     * @param callable(RecordPart): array<int, AudioTrack|SubtitleTrack> $tracks
     *
     * @return list<array{name: string, episodes_count: int|null, sources: list<string>}>
     */
    private function teams(array $parts, callable $tracks): array
    {
        $teams = [];

        foreach ($parts as $part) {
            foreach ($tracks($part) as $track) {
                if ($track->team === null) {
                    continue;
                }

                $key = TextNormalizer::variantKey($track->team);
                $teams[$key] ??= ['name' => $track->team, 'episodes_count' => null, 'sources' => []];
                $teams[$key]['episodes_count'] = max($teams[$key]['episodes_count'], $track->episodesCount);
                $teams[$key]['sources'] = array_values(array_unique([...$teams[$key]['sources'], $part->record->id]));
            }
        }

        return array_values($teams);
    }

    /**
     * @param list<RecordPart> $parts
     */
    private function type(array $parts): ?AnimeTypeEnum
    {
        $types = array_values(array_filter(array_map(static fn (RecordPart $part): ?AnimeTypeEnum => $part->record->type, $parts)));

        // A source that says ONA is precise, while TV may only mean that the page has a season number.
        if (in_array(AnimeTypeEnum::ONA, $types, true)) {
            $types = array_values(array_filter($types, static fn (AnimeTypeEnum $type): bool => $type !== AnimeTypeEnum::TV));
        }

        $type = $this->mostFrequent(array_map(static fn (AnimeTypeEnum $type): int => $type->value, $types));

        return $type === null ? null : AnimeTypeEnum::from($type);
    }

    /**
     * Equal texts become one variant with several sources. More widespread variants come first.
     *
     * @param list<RecordPart> $parts
     * @param callable(RecordPart): array<int, string> $texts
     *
     * @return list<array{text: string, sources: list<string>}>
     */
    private function variants(array $parts, callable $texts): array
    {
        $variants = [];

        foreach ($parts as $part) {
            foreach ($texts($part) as $text) {
                $key = TextNormalizer::variantKey($text);
                $variants[$key] ??= ['text' => $text, 'sources' => []];
                $variants[$key]['sources'] = array_values(array_unique([...$variants[$key]['sources'], $part->record->id]));
            }
        }

        $variants = array_values($variants);
        usort($variants, static fn (array $first, array $second): int => count($second['sources']) <=> count($first['sources']));

        return $variants;
    }

    /**
     * @param list<RecordPart> $parts
     * @param list<string> $ambiguous
     * @param list<string> $ignoredReferences
     *
     * @return list<RecordWarning>
     */
    private function warnings(array $parts, array $ambiguous, array $ignoredReferences): array
    {
        $warnings = [];

        foreach ($parts as $part) {
            foreach ($part->record->warnings as $warning) {
                if ($warning->level === DataWarningLevelEnum::Review) {
                    $warnings[] = new RecordWarning($warning->code, $warning->level, "{$part->record->id}: {$warning->message}");
                }
            }
        }

        if (count($ambiguous) > 1) {
            $warnings[] = new RecordWarning('ambiguous_match', DataWarningLevelEnum::Review, 'Підходить до кількох різних аніме: ' . implode(', ', $ambiguous));
        }

        if (($different = $this->recordsWithOtherTitles($parts)) !== []) {
            $warnings[] = new RecordWarning('titles_differ', DataWarningLevelEnum::Review, 'Той самий MAL чи AniDB ID, але зовсім інша назва: ' . implode(', ', $different));
        }

        if (($conflicting = $this->recordsWithConflictingId($parts)) !== []) {
            $warnings[] = new RecordWarning('same_id_conflict', DataWarningLevelEnum::Review, 'Той самий MAL чи AniDB ID, але різні сезони, роки або типи: ' . implode(', ', $conflicting));
        }

        if ($ignoredReferences !== []) {
            $warnings[] = new RecordWarning('override_reference_ignored', DataWarningLevelEnum::Review, 'Посилання у виправленні не подіяли: ' . implode(', ', $ignoredReferences));
        }

        if ($this->hasNumberingConflict($parts)) {
            $warnings[] = new RecordWarning('numbering_conflict', DataWarningLevelEnum::Info, 'Джерела по-різному нумерують серії');
        }

        return $warnings;
    }
}
