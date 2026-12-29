<?php

namespace App\Domain\AnimeImport\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ImportSourceEnum: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case Console = 'console';

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Admin => 'indigo',
            self::Console => 'cyan',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Адмінка',
            self::Console => 'Консоль',
        };
    }
}
