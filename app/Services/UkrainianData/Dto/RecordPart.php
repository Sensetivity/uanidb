<?php

namespace App\Services\UkrainianData\Dto;

use App\Services\UkrainianData\Support\TypeComparison;

/**
 * The part of a source page that describes one season.
 */
readonly class RecordPart
{
    /**
     * @param bool $isShared The page describes several seasons, so its year and identifiers are not exact
     * @param list<string> $titleKeys
     * @param list<string> $ukrainianKeys
     * @param list<EpisodeTitle> $episodes
     * @param list<string> $sameAs
     * @param list<string> $notSameAs
     */
    public function __construct(
        public SourceRecord $record,
        public int $season,
        public bool $seasonAssumed,
        public bool $isShared,
        public ?int $malId,
        public ?int $anidbId,
        public array $titleKeys,
        public array $ukrainianKeys,
        public array $episodes,
        public ?int $episodesTotal,
        public array $sameAs = [],
        public array $notSameAs = [],
    ) {}

    /**
     * Whether years and types allow both parts to be the same anime.
     */
    public function isPlausibleWith(self $other): bool
    {
        [$one, $two] = [$this->record, $other->record];

        if ($one->yearFrom !== null && $two->yearFrom !== null && max($one->yearFrom, $two->yearFrom) - min($one->yearTo ?? $one->yearFrom, $two->yearTo ?? $two->yearFrom) > 1) {
            return false;
        }

        return ! TypeComparison::contradicts($one->type, $this->episodeCount(), $two->type, $other->episodeCount());
    }

    /**
     * Whether an override of either part says that these are different anime.
     */
    public function isRejectedBy(self $other): bool
    {
        return in_array($other->record->id, $this->notSameAs, true) || in_array($this->record->id, $other->notSameAs, true);
    }

    private function episodeCount(): int
    {
        return max($this->record->episodesTotal ?? 0, $this->record->episodesAvailable ?? 0, count($this->episodes));
    }
}
