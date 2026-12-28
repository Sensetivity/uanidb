<?php

namespace App\Domain\Catalog\Enums;

enum PersonSortEnum: string
{
    case Name = 'name';

    public function getLabel(): string
    {
        return match ($this) {
            self::Name => 'За алфавітом',
        };
    }
}
