<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum SourceTypeEnum: int implements HasLabel
{
    case BOOK = 11;
    case CARD_GAME = 10;
    case DIGITAL_MANGA = 5;
    case FOUR_KOMA_MANGA = 3;
    case GAME = 9;
    case LIGHT_NOVEL = 7;
    case MANGA = 2;
    case MIXED_MEDIA = 16;
    case MUSIC = 14;
    case NOVEL = 6;
    case ORIGINAL = 1;
    case OTHER = 99;
    case PICTURE_BOOK = 12;
    case RADIO = 13;
    case VISUAL_NOVEL = 8;
    case WEB_MANGA = 4;
    case WEB_NOVEL = 15;

    private const MAP = [
        'manga' => self::MANGA,
        'light novel' => self::LIGHT_NOVEL,
        'novel' => self::NOVEL,
        'original' => self::ORIGINAL,
        'game' => self::GAME,
        'visual novel' => self::VISUAL_NOVEL,
        'card game' => self::CARD_GAME,
        'book' => self::BOOK,
        'picture book' => self::PICTURE_BOOK,
        'radio' => self::RADIO,
        'music' => self::MUSIC,
        '4-koma manga' => self::FOUR_KOMA_MANGA,
        'web manga' => self::WEB_MANGA,
        'web novel' => self::WEB_NOVEL,
        'mixed media' => self::MIXED_MEDIA,
    ];

    public static function fromString(string $source): ?self
    {
        return self::MAP[strtolower($source)] ?? null;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::ORIGINAL => 'Оригінал',
            self::MANGA => 'Манґа',
            self::FOUR_KOMA_MANGA => 'Йонкома-манґа',
            self::WEB_MANGA => 'Веб-манґа',
            self::DIGITAL_MANGA => 'Цифрова манґа',
            self::NOVEL => 'Роман',
            self::LIGHT_NOVEL => 'Ранобе',
            self::WEB_NOVEL => 'Веброман',
            self::VISUAL_NOVEL => 'Візуальний роман',
            self::GAME => 'Відеогра',
            self::CARD_GAME => 'Карткова гра',
            self::BOOK => 'Книга',
            self::PICTURE_BOOK => 'Книжка-картинка',
            self::RADIO => 'Радіо',
            self::MUSIC => 'Музика',
            self::MIXED_MEDIA => 'Мікс-медіа',
            self::OTHER => 'Інше',
        };
    }
}
