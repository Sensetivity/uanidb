<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;

/**
 * One anime of the offline catalog file. Season and year are either both known or both null.
 */
readonly class CatalogEntryDto
{
    /**
     * @param list<int> $malIds
     * @param list<array{site: AnimeExternalSiteEnum, id: string}> $externalIds
     * @param list<string> $synonyms
     */
    public function __construct(
        public array $malIds,
        public string $title,
        public AnimeTypeEnum $type,
        public ?AnimeStatusEnum $status,
        public ?int $episodeCount,
        public ?int $duration,
        public ?string $imageUrl,
        public ?SeasonOfYearEnum $season,
        public ?int $year,
        public array $externalIds,
        public array $synonyms,
        public ?float $score,
        public bool $isHentai,
    ) {}
}
