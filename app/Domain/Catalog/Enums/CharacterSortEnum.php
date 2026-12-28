<?php

namespace App\Domain\Catalog\Enums;

enum CharacterSortEnum: string
{
    case Name = 'name';

    public function getLabel(): string
    {
        return match ($this) {
            self::Name => 'За алфавітом',
        };
    }
}
