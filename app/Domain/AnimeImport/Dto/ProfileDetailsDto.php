<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\Catalog\Enums\DatePrecisionEnum;
use Carbon\CarbonInterface;

readonly class ProfileDetailsDto
{
    public function __construct(
        public ?string            $about = null,
        public ?string            $japaneseName = null,
        public ?CarbonInterface   $birthDate = null,
        public ?CarbonInterface   $establishedAt = null,
        public ?DatePrecisionEnum $establishedPrecision = null,
        public ?string            $logoUrl = null,
        public ?string            $website = null,
    ) {}
}
