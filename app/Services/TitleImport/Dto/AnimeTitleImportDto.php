<?php

namespace App\Services\TitleImport\Dto;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;

class AnimeTitleImportDto
{
    public function __construct(
        public readonly string $title,
        public readonly AnimeTitleTypeEnum $source,
    ) {}
}
