<?php

namespace App\Domain\AnimeDescriptions\Enums;

use Filament\Support\Contracts\HasLabel;

enum DescriptionStageEnum: string implements HasLabel
{
    case Checking = 'checking';
    case Facts = 'facts';
    case Writing = 'writing';

    public function getLabel(): string
    {
        return match ($this) {
            self::Facts => 'Збирає факти',
            self::Writing => 'Пише текст',
            self::Checking => 'Перевіряє текст',
        };
    }
}
