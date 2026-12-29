<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum AnimeRelationEnum: int implements HasLabel
{
    case ADAPTATION = 5;
    case ALTERNATIVE = 3;
    case CHARACTER_STORY = 9;
    case FULL_STORY = 10;
    case OTHER = 99;
    case PARENT_STORY = 8;
    case PREQUEL = 2;
    case SEQUEL = 1;
    case SIDE_STORY = 6;
    case SPIN_OFF = 4;
    case SUMMARY = 7;

    private const MAP = [
        'sequel' => AnimeRelationEnum::SEQUEL,
        'prequel' => AnimeRelationEnum::PREQUEL,
        'side story' => AnimeRelationEnum::SIDE_STORY,
        'spin-off' => AnimeRelationEnum::SPIN_OFF,
        'adaptation' => AnimeRelationEnum::ADAPTATION,
        'alternative' => AnimeRelationEnum::ALTERNATIVE,
        'summary' => AnimeRelationEnum::SUMMARY,
        'parent' => AnimeRelationEnum::PARENT_STORY,
        'character' => AnimeRelationEnum::CHARACTER_STORY,
        'full story' => AnimeRelationEnum::FULL_STORY,
        'other' => AnimeRelationEnum::OTHER,
    ];

    public static function fromString(string $relation): ?AnimeRelationEnum
    {
        return self::MAP[$relation] ?? null;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::SEQUEL => 'Продовження',
            self::PREQUEL => 'Передісторія',
            self::ALTERNATIVE => 'Альтернативна версія',
            self::SPIN_OFF => 'Відгалуження',
            self::ADAPTATION => 'Адаптація',
            self::SIDE_STORY => 'Побічна історія',
            self::SUMMARY => 'Стислий огляд',
            self::PARENT_STORY => 'Оригінальна історія',
            self::CHARACTER_STORY => 'Історія персонажа',
            self::FULL_STORY => 'Повна версія',
            self::OTHER => 'Інше',
        };
    }

    public function inverse(): ?self
    {
        return match ($this) {
            self::PREQUEL => self::SEQUEL,
            self::SEQUEL => self::PREQUEL,
            self::SIDE_STORY => self::PARENT_STORY,
            self::PARENT_STORY => self::SIDE_STORY,
            self::SUMMARY => self::FULL_STORY,
            self::FULL_STORY => self::SUMMARY,
            self::ALTERNATIVE => self::ALTERNATIVE,
            default => null,
        };
    }
}
