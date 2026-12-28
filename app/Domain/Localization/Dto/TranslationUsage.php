<?php

namespace App\Domain\Localization\Dto;

readonly class TranslationUsage
{
    public function __construct(
        public int $characterCount,
        public int $characterLimit,
    ) {}
}
