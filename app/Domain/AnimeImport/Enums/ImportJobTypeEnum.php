<?php

namespace App\Domain\AnimeImport\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ImportJobTypeEnum: int implements HasColor, HasLabel
{
    case DownloadImages = 5;
    case ImportAniDbEpisodeTitles = 8;
    case ImportAniDbTitles = 7;
    case ImportAnime = 1;
    case ImportCharactersStaff = 3;
    case ImportEpisodes = 2;
    case ImportVideos = 4;
    case TranslateAnime = 6;

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::ImportAnime => 'indigo',
            self::ImportEpisodes => 'info',
            self::ImportCharactersStaff => 'teal',
            self::ImportVideos => 'fuchsia',
            self::DownloadImages => 'sky',
            self::TranslateAnime => 'violet',
            self::ImportAniDbTitles => 'cyan',
            self::ImportAniDbEpisodeTitles => 'emerald',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::ImportAnime => 'Імпорт аніме',
            self::ImportEpisodes => 'Імпорт епізодів',
            self::ImportCharactersStaff => 'Імпорт персонажів і персоналу',
            self::ImportVideos => 'Імпорт відео',
            self::DownloadImages => 'Завантаження зображень',
            self::TranslateAnime => 'Переклад аніме',
            self::ImportAniDbTitles => 'Імпорт назв AniDB',
            self::ImportAniDbEpisodeTitles => 'Імпорт назв епізодів AniDB',
        };
    }
}
