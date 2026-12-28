<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\AnimeImport\Enums\MalEntryTypeEnum;

readonly class RelatedAnimeEntryDto
{
    public function __construct(
        public int $malId,
        public MalEntryTypeEnum $type,
        public string $name,
    ) {}
}
