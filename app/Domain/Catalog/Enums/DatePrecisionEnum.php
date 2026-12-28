<?php

namespace App\Domain\Catalog\Enums;

use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

enum DatePrecisionEnum: string implements HasLabel
{
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';

    public function format(CarbonInterface $date): string
    {
        return $date->format(match ($this) {
            self::Day => 'd.m.Y',
            self::Month => 'm.Y',
            self::Year => 'Y',
        });
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Day => 'День, місяць і рік',
            self::Month => 'Лише місяць і рік',
            self::Year => 'Лише рік',
        };
    }
}
