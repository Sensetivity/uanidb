<?php

namespace App\Domain\AnimeImport\Dto;

class EpisodeTitleImportDto
{
    public function __construct(
        public readonly string $titleUk,
    ) {}
}
