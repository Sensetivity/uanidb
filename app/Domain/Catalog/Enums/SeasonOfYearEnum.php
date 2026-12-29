<?php

namespace App\Domain\Catalog\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

enum SeasonOfYearEnum: int implements HasColor, HasIcon, HasLabel
{
    case Fall = 4;
    case Spring = 2;
    case Summer = 3;
    case Winter = 1;

    private const MAP = [
        'winter' => self::Winter,
        'spring' => self::Spring,
        'summer' => self::Summer,
        'fall' => self::Fall,
    ];

    public static function fromString(string $season): ?self
    {
        return self::MAP[strtolower($season)] ?? null;
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Winter => 'sky',
            self::Spring => 'emerald',
            self::Summer => 'yellow',
            self::Fall => 'orange',
        };
    }

    public function getEmoji(): string
    {
        return match ($this) {
            self::Winter => '❄️',
            self::Spring => '🌸',
            self::Summer => '☀️',
            self::Fall => '🍂',
        };
    }

    // @phpstan-ignore return.unusedType, return.unusedType (Keep the full Filament HasIcon signature.)
    public function getIcon(): string|BackedEnum|Htmlable|null
    {
        return match ($this) {
            self::Winter => Heroicon::OutlinedSparkles,
            self::Spring => Heroicon::OutlinedCloud,
            self::Summer => Heroicon::OutlinedSun,
            self::Fall => Heroicon::OutlinedSwatch,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Winter => 'Зима',
            self::Spring => 'Весна',
            self::Summer => 'Літо',
            self::Fall => 'Осінь',
        };
    }
}
