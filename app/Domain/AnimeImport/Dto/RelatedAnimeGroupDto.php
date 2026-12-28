<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\Catalog\Enums\AnimeRelationEnum;

readonly class RelatedAnimeGroupDto
{
    /**
     * @param array<RelatedAnimeEntryDto> $entries
     */
    public function __construct(
        public AnimeRelationEnum $relation,
        public array $entries,
    ) {}
}
