<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum AnimeStatusEnum: int implements HasColor, HasIcon, HasLabel
{
    case AIRING = 1;
    case FINISHED = 2;
    case NOT_YET_AIRED = 3;

    private const MAP = [
        'airing' => self::AIRING,
        'currently airing' => self::AIRING,
        'finished airing' => self::FINISHED,
        'complete' => self::FINISHED,
        'completed' => self::FINISHED,
        'not yet aired' => self::NOT_YET_AIRED,
        'upcoming' => self::NOT_YET_AIRED,
    ];

    public static function fromSlug(string $slug): ?self
    {
        return match (strtolower($slug)) {
            'airing' => self::AIRING,
            'finished' => self::FINISHED,
            'upcoming' => self::NOT_YET_AIRED,
            default => null,
        };
    }

    public static function fromString(string $status): self
    {
        return self::MAP[strtolower($status)] ?? self::NOT_YET_AIRED;
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::AIRING => 'success',
            self::FINISHED => 'gray',
            self::NOT_YET_AIRED => 'sky',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::AIRING => Heroicon::OutlinedPlay,
            self::FINISHED => Heroicon::OutlinedCheck,
            self::NOT_YET_AIRED => Heroicon::OutlinedClock,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::AIRING => 'Виходить',
            self::FINISHED => 'Завершено',
            self::NOT_YET_AIRED => 'Ще не вийшло',
        };
    }

    public function slug(): string
    {
        return match ($this) {
            self::AIRING => 'airing',
            self::FINISHED => 'finished',
            self::NOT_YET_AIRED => 'upcoming',
        };
    }
}
