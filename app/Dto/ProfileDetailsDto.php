<?php

namespace App\Dto;

use Carbon\CarbonInterface;

readonly class ProfileDetailsDto
{
    public function __construct(
        public ?string $about = null,
        public ?string $japaneseName = null,
        public ?CarbonInterface $birthDate = null,
        public ?CarbonInterface $establishedAt = null,
        public ?string $logoUrl = null,
        public ?string $website = null,
    ) {}
}
