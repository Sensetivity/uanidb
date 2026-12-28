<?php

namespace App\Domain\AnimeImport\Dto;

readonly class MalEntryDto
{
    public function __construct(
        public int $malId,
        public string $name,
    ) {}
}
