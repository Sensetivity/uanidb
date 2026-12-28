<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use Carbon\Carbon;

class AnimeDto
{
    /**
     * @param array<AnimeTitleDto> $titles
     * @param array<MalEntryDto> $genres
     * @param array<MalEntryDto> $themes
     * @param array<MalEntryDto> $studios
     * @param array<MalEntryDto> $producers
     * @param array<MalEntryDto> $licensors
     * @param array<RelatedAnimeGroupDto> $relatedAnime
     * @param array<ExternalLinkDto> $externalLinks
     */
    public function __construct(
        public readonly int              $malId,
        public readonly string           $title,
        public readonly AnimeTypeEnum    $type,
        public readonly ?string          $synopsis = null,
        public readonly ?int             $episodeCount = null,
        public readonly ?AnimeStatusEnum $status = null,
        public readonly ?Carbon          $airedFrom = null,
        public readonly ?Carbon          $airedTo = null,
        public readonly ?string          $airedString = null,
        public readonly ?bool            $airedUnknown = null,
        public readonly ?string          $broadcast = null,
        public readonly ?SourceTypeEnum  $sourceType = null,
        public readonly ?int             $duration = null,
        public readonly ?AnimeRatingEnum $rating = null,
        public readonly ?float           $score = null,
        public readonly ?int             $rank = null,
        public readonly ?float           $popularity = null,
        public readonly ?string          $imageUrl = null,
        public readonly ?string          $season = null,
        public readonly ?int             $year = null,
        public readonly array            $titles = [],
        public readonly array            $genres = [],
        public readonly array            $themes = [],
        public readonly array            $studios = [],
        public readonly array            $producers = [],
        public readonly array            $licensors = [],
        public readonly array            $relatedAnime = [],
        public readonly array            $externalLinks = [],
    ) {}
}
