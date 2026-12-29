<?php

namespace App\Domain\Help\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum HelpCategoryEnum: int implements HasColor, HasIcon, HasLabel
{
    case Catalog = 3;
    case Import = 1;
    case Maintenance = 4;
    case Translation = 2;

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Import => 'info',
            self::Translation => 'violet',
            self::Catalog => 'teal',
            self::Maintenance => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Import => Heroicon::OutlinedArrowDownTray,
            self::Translation => Heroicon::OutlinedLanguage,
            self::Catalog => Heroicon::OutlinedRectangleStack,
            self::Maintenance => Heroicon::OutlinedWrenchScrewdriver,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Import => 'Імпорт',
            self::Translation => 'Переклад',
            self::Catalog => 'Каталог',
            self::Maintenance => 'Обслуговування',
        };
    }
}
