<?php

namespace App\Domain\Watchlist\Enums;

use Filament\Support\Contracts\HasLabel;

enum WatchlistStatusEnum: int implements HasLabel
{
    case COMPLETED = 2;
    case DROPPED = 4;
    case ON_HOLD = 3;
    case PLAN_TO_WATCH = 5;
    case WATCHING = 1;

    public function getLabel(): string
    {
        return match ($this) {
            self::WATCHING => 'Дивлюся',
            self::COMPLETED => 'Переглянуто',
            self::ON_HOLD => 'Відкладено',
            self::DROPPED => 'Покинуто',
            self::PLAN_TO_WATCH => 'Планую дивитися',
        };
    }
}
