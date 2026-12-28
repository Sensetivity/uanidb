<?php

namespace App\Domain\AnimeImport\Dto;

readonly class ExternalLinkDto
{
    public function __construct(
        public string $name,
        public string $url,
    ) {}
}
