<?php

namespace App\Services\UkrainianData\Dto;

use App\Enums\AnimeTypeEnum;

readonly class ParsedTitle
{
    /**
     * @param list<string> $titlesUk
     * @param list<string> $titlesOriginal
     * @param list<int> $seasons
     */
    public function __construct(
        public array $titlesUk = [],
        public array $titlesOriginal = [],
        public ?int $yearFrom = null,
        public ?int $yearTo = null,
        public array $seasons = [],
        public ?int $episodesAvailable = null,
        public ?int $episodesTotal = null,
        public ?AnimeTypeEnum $type = null,
    ) {}
}
