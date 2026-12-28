<?php

namespace App\Domain\AnimeDescriptions\Enums;

use Filament\Support\Contracts\HasLabel;

enum DescriptionSourceEnum: string implements HasLabel
{
    case Ann = 'ann';
    case Mal = 'mal';
    case Ukrainian = 'ukrainian';
    case Wikipedia = 'wikipedia';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ann => 'Anime News Network',
            self::Mal => 'MyAnimeList',
            self::Ukrainian => 'Українські сайти',
            self::Wikipedia => 'Вікіпедія',
        };
    }
}
