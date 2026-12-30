<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where an ID came from. A smaller number wins when the sources disagree.
 */
enum ExternalIdSourceEnum: int implements HasColor, HasLabel
{
    case File = 3;
    case Mal = 2;
    case Manual = 1;

    // @phpstan-ignore return.unusedType, return.unusedType (Keep the full Filament HasColor signature.)
    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Manual => 'teal',
            self::Mal => 'purple',
            self::File => 'gray',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Вручну',
            self::Mal => 'MAL',
            self::File => 'Файл',
        };
    }
}
