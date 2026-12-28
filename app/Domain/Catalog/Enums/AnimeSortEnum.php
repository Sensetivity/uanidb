<?php

namespace App\Domain\Catalog\Enums;

enum AnimeSortEnum: string
{
    case LeastPopular = 'popularity-asc';
    case Newest = 'newest';
    case Oldest = 'oldest';
    case Popularity = 'popularity';
    case Score = 'score';
    case ScoreAsc = 'score-asc';
    case TitleAsc = 'title-asc';
    case TitleDesc = 'title-desc';

    public function column(): string
    {
        return match ($this) {
            self::Popularity, self::LeastPopular => 'popularity',
            self::Score, self::ScoreAsc => 'score',
            self::Newest, self::Oldest => 'aired_from',
            self::TitleAsc, self::TitleDesc => 'title',
        };
    }

    /** @return 'asc'|'desc' */
    public function direction(): string
    {
        return match ($this) {
            self::TitleAsc, self::ScoreAsc, self::Oldest, self::LeastPopular => 'asc',
            default => 'desc',
        };
    }

    public static function fromQuery(?string $value): self
    {
        return match ($value) {
            '-title' => self::TitleAsc,
            'title' => self::TitleDesc,
            'aired_from' => self::Newest,
            '-aired_from' => self::Oldest,
            '-score' => self::ScoreAsc,
            '-popularity' => self::LeastPopular,
            default => self::tryFrom($value ?? '') ?? self::Popularity,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Popularity => 'Популярність',
            self::LeastPopular => 'Спочатку менш популярні',
            self::Oldest => 'Спочатку найстаріші',
            self::ScoreAsc => 'Рейтинг за зростанням',
            self::Score => 'Рейтинг',
            self::Newest => 'Новизна',
            self::TitleAsc => 'Назва (А-Я)',
            self::TitleDesc => 'Назва (Я-А)',
        };
    }
}
