<?php

namespace App\Services\UkrainianData;

use App\Services\UkrainianData\Dto\AnimeEntry;
use App\Services\UkrainianData\Dto\RecordPart;
use App\Services\UkrainianData\Dto\SourceRecord;
use Closure;

/**
 * Joins records of different sources that describe the same season or film.
 *
 * Joining works in steps, from the most reliable evidence to the weakest. Within a step all connections are
 * examined together, so the result does not depend on the order of records.
 */
class RecordMerger
{
    private const SIMILARITY_PREFIX = 5;

    public function __construct(
        private readonly RecordSplitter $splitter = new RecordSplitter(),
        private readonly AnimeEntryBuilder $builder = new AnimeEntryBuilder(),
    ) {}

    /**
     * @param iterable<SourceRecord> $records
     * @param array<string, array<string, mixed>> $overrides
     *
     * @return list<AnimeEntry>
     */
    public function merge(iterable $records, array $overrides): array
    {
        $parts = [];

        foreach ($records as $record) {
            array_push($parts, ...$this->splitter->split($record, $overrides[$record->id] ?? null));
        }

        usort($parts, static fn (RecordPart $first, RecordPart $second): int => strnatcmp($first->record->id, $second->record->id) ?: $first->season <=> $second->season);

        $byRecord = [];

        foreach ($parts as $index => $part) {
            $byRecord[$part->record->id][] = $index;
        }

        $clusters = $this->groupByMalId($parts);
        $differs = fn (int $a, int $b): bool => $this->differs($parts[$a], $parts[$b]);
        $contradicts = fn (int $a, int $b): bool => $this->contradicts($parts[$a], $parts[$b]);

        // Earlier connections stay in the later steps: weaker evidence must not settle what stronger evidence left open.
        $connections = $this->manualConnections($parts, $byRecord);
        [$clusters] = $this->join($clusters, $connections, $differs);
        array_push($connections, ...$this->anidbConnections($parts));
        [$clusters] = $this->join($clusters, $connections, $differs);
        array_push($connections, ...$this->likelyConnections($parts, $byRecord));
        [$clusters, $ambiguous] = $this->join($clusters, $connections, $contradicts);

        $possible = $this->possibleMatches($parts, $clusters, $ambiguous);
        $clusters = array_map(static fn (array $cluster): array => array_map(static fn (int $index): RecordPart => $parts[$index], $cluster), $clusters);

        return $this->builder->build($clusters, $possible);
    }

    /**
     * @param list<RecordPart> $parts
     *
     * @return list<array{int, int}>
     */
    private function anidbConnections(array $parts): array
    {
        $byId = [];
        $connections = [];

        foreach ($parts as $index => $part) {
            if ($part->anidbId === null) {
                continue;
            }

            foreach ($byId[$part->anidbId] ?? [] as $other) {
                if (! $this->differs($part, $parts[$other])) {
                    $connections[] = [$other, $index];
                }
            }

            $byId[$part->anidbId][] = $index;
        }

        return $connections;
    }

    /**
     * @param array<int, array<int, true>> $neighbours
     * @param array<int, mixed> $nodes
     *
     * @return list<list<int>>
     */
    private function components(array $nodes, array $neighbours): array
    {
        $components = [];
        $visited = [];

        foreach (array_keys($nodes) as $start) {
            if (isset($visited[$start])) {
                continue;
            }

            $visited[$start] = true;
            $component = [];
            $queue = [$start];

            while (($node = array_pop($queue)) !== null) {
                $component[] = $node;

                foreach (array_keys($neighbours[$node] ?? []) as $neighbour) {
                    if (array_key_exists($neighbour, $nodes) && ! isset($visited[$neighbour])) {
                        $visited[$neighbour] = true;
                        $queue[] = $neighbour;
                    }
                }
            }

            sort($component);
            $components[] = $component;
        }

        return $components;
    }

    private function contradicts(RecordPart $first, RecordPart $second): bool
    {
        return $this->differs($first, $second) || ! $first->isPlausibleWith($second);
    }

    /**
     * Contradictions that no evidence can outweigh.
     */
    private function differs(RecordPart $first, RecordPart $second): bool
    {
        return ($first->malId !== null && $second->malId !== null && $first->malId !== $second->malId)
            || $first->record->id === $second->record->id
            || in_array($second->record->id, $first->notSameAs, true)
            || in_array($first->record->id, $second->notSameAs, true);
    }

    /**
     * @param list<RecordPart> $parts
     *
     * @return list<list<int>>
     */
    private function groupByMalId(array $parts): array
    {
        $clusters = [];

        foreach ($parts as $index => $part) {
            $clusters[$part->malId === null ? "part-{$index}" : "mal-{$part->malId}"][] = $index;
        }

        return array_values($clusters);
    }

    private function isSameYear(RecordPart $first, RecordPart $second): bool
    {
        return $first->isShared || $second->isShared || ($first->record->yearFrom !== null && $first->record->yearFrom === $second->record->yearFrom);
    }

    private function isSimilar(string $first, string $second): bool
    {
        $shorter = min(strlen($first), strlen($second));

        if ($shorter < 6) {
            return false;
        }

        return str_starts_with($first, $second)
            || str_starts_with($second, $first)
            || (abs(strlen($first) - strlen($second)) <= 3 && levenshtein($first, $second) <= max(1, intdiv($shorter, 10)));
    }

    /**
     * Join connected clusters unless they contradict each other. A cluster between two contradicting sides stays separate.
     *
     * @param list<list<int>> $clusters
     * @param list<array{int, int}> $connections
     * @param Closure(int, int): bool $contradicts
     *
     * @return array{list<list<int>>, list<array{int, int}>} New clusters and pairs of parts that could not be joined
     */
    private function join(array $clusters, array $connections, Closure $contradicts): array
    {
        $clusterOf = [];

        foreach ($clusters as $cluster => $indexes) {
            foreach ($indexes as $index) {
                $clusterOf[$index] = $cluster;
            }
        }

        $neighbours = [];

        foreach ($connections as [$a, $b]) {
            if ($clusterOf[$a] !== $clusterOf[$b]) {
                $neighbours[$clusterOf[$a]][$clusterOf[$b]] = true;
                $neighbours[$clusterOf[$b]][$clusterOf[$a]] = true;
            }
        }

        $clash = static fn (int $a, int $b): bool => array_any(
            $clusters[$a],
            static fn (int $first): bool => array_any($clusters[$b], static fn (int $second): bool => $contradicts($first, $second)),
        );
        $result = [];
        $ambiguous = [];

        foreach ($this->components($clusters, $neighbours) as $component) {
            foreach ($this->resolve($component, $neighbours, $clash, $clusters, $ambiguous) as $group) {
                $indexes = array_merge(...array_map(static fn (int $cluster): array => $clusters[$cluster], $group));
                sort($indexes);
                $result[] = $indexes;
            }
        }

        return [$result, $ambiguous];
    }

    /**
     * Links between pages, and equal titles supported by the year or the IMDb ID.
     *
     * @param list<RecordPart> $parts
     * @param array<string, list<int>> $byRecord
     *
     * @return list<array{int, int}>
     */
    private function likelyConnections(array $parts, array $byRecord): array
    {
        $connections = [];

        foreach ($parts as $index => $part) {
            foreach ($part->record->linkedRecords as $linked) {
                foreach ($byRecord[$linked] ?? [] as $other) {
                    if ($parts[$other]->season === $part->season && ! $this->contradicts($part, $parts[$other])) {
                        $connections[] = [$index, $other];
                    }
                }
            }
        }

        foreach ($this->pairs($parts, static fn (RecordPart $part): array => $part->titleKeys) as [$a, $b]) {
            $isSameImdbId = $parts[$a]->record->imdbId !== null && $parts[$a]->record->imdbId === $parts[$b]->record->imdbId;

            if (($isSameImdbId || $this->isSameYear($parts[$a], $parts[$b])) && ! $this->contradicts($parts[$a], $parts[$b])) {
                $connections[] = [$a, $b];
            }
        }

        return $connections;
    }

    /**
     * @param list<RecordPart> $parts
     * @param array<string, list<int>> $byRecord
     *
     * @return list<array{int, int}>
     */
    private function manualConnections(array $parts, array $byRecord): array
    {
        $connections = [];

        foreach ($parts as $index => $part) {
            foreach ($part->sameAs as $id) {
                $others = $byRecord[$id] ?? [];
                $isExact = count($others) === 1 && count($byRecord[$part->record->id]) === 1;

                foreach ($others as $other) {
                    if (($isExact || $parts[$other]->season === $part->season) && ! $this->differs($part, $parts[$other])) {
                        $connections[] = [$index, $other];
                    }
                }
            }
        }

        return $connections;
    }

    /**
     * Pairs of parts that share a key and a season.
     *
     * @param list<RecordPart> $parts
     * @param Closure(RecordPart): list<string> $keys
     *
     * @return iterable<array{int, int}>
     */
    private function pairs(array $parts, Closure $keys): iterable
    {
        $buckets = [];

        foreach ($parts as $index => $part) {
            foreach (array_unique($keys($part)) as $key) {
                $buckets["{$part->season}|{$key}"][] = $index;
            }
        }

        foreach ($buckets as $bucket) {
            foreach ($bucket as $position => $a) {
                foreach (array_slice($bucket, $position + 1) as $b) {
                    yield [$a, $b];
                }
            }
        }
    }

    /**
     * @param list<RecordPart> $parts
     * @param list<list<int>> $clusters
     * @param list<array{int, int}> $ambiguous
     *
     * @return array<int, array<int, string>> Reasons by cluster and matching cluster
     */
    private function possibleMatches(array $parts, array $clusters, array $ambiguous): array
    {
        $clusterOf = [];

        foreach ($clusters as $cluster => $indexes) {
            foreach ($indexes as $index) {
                $clusterOf[$index] = $cluster;
            }
        }

        $matches = [];
        $add = function (int $a, int $b, string $reason) use (&$matches, $clusterOf, $parts): void {
            [$first, $second] = [$parts[$a], $parts[$b]];
            $isRejected = in_array($second->record->id, $first->notSameAs, true) || in_array($first->record->id, $second->notSameAs, true);

            if ($clusterOf[$a] !== $clusterOf[$b] && $first->record->id !== $second->record->id && ! $isRejected && $first->isPlausibleWith($second)) {
                $matches[$clusterOf[$a]][$clusterOf[$b]] ??= $reason;
                $matches[$clusterOf[$b]][$clusterOf[$a]] ??= $reason;
            }
        };

        foreach ($ambiguous as [$a, $b]) {
            $add($a, $b, 'ambiguous');
        }

        foreach ($this->pairs($parts, static fn (RecordPart $part): array => $part->titleKeys) as [$a, $b]) {
            $add($a, $b, 'same_title');
        }

        foreach ($this->pairs($parts, static fn (RecordPart $part): array => $part->ukrainianKeys) as [$a, $b]) {
            $add($a, $b, 'same_ukrainian_title');
        }

        $prefixes = static fn (RecordPart $part): array => array_map(static fn (string $key): string => mb_substr($key, 0, self::SIMILARITY_PREFIX), $part->titleKeys);

        foreach ($this->pairs($parts, $prefixes) as [$a, $b]) {
            if (array_any($parts[$a]->titleKeys, fn (string $first): bool => array_any($parts[$b]->titleKeys, fn (string $second): bool => $this->isSimilar($first, $second)))) {
                $add($a, $b, 'similar_title');
            }
        }

        return $matches;
    }

    /**
     * @param list<int> $component Connected clusters
     * @param array<int, array<int, true>> $neighbours
     * @param Closure(int, int): bool $clash
     * @param list<list<int>> $clusters
     * @param list<array{int, int}> $ambiguous
     *
     * @return list<list<int>> Clusters to join
     */
    private function resolve(array $component, array $neighbours, Closure $clash, array $clusters, array &$ambiguous): array
    {
        $clashing = [];

        foreach ($component as $position => $a) {
            foreach (array_slice($component, $position + 1) as $b) {
                if ($clash($a, $b)) {
                    $clashing[$a][$b] = $clashing[$b][$a] = true;
                }
            }
        }

        if ($clashing === []) {
            return [$component];
        }

        $sides = [];

        foreach ($this->components($clashing, $neighbours) as $side) {
            $isConsistent = ! array_any($side, static fn (int $a): bool => array_any($side, static fn (int $b): bool => isset($clashing[$a][$b])));
            array_push($sides, ...($isConsistent ? [$side] : array_map(static fn (int $cluster): array => [$cluster], $side)));
        }

        $groups = $sides;
        $neutral = array_diff_key(array_flip($component), $clashing);

        foreach ($this->components($neutral, $neighbours) as $middle) {
            $adjacent = array_keys(array_filter($sides, static fn (array $side): bool => array_any(
                $middle,
                static fn (int $cluster): bool => array_any($side, static fn (int $other): bool => isset($neighbours[$cluster][$other])),
            )));

            if (count($adjacent) === 1) {
                array_push($groups[$adjacent[0]], ...$middle);

                continue;
            }

            $groups[] = $middle;

            foreach ($adjacent as $side) {
                $ambiguous[] = [$clusters[$middle[0]][0], $clusters[$sides[$side][0]][0]];
            }
        }

        return $groups;
    }
}
