<?php

namespace App\Domain\AnimeDescriptions\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProblemTypeEnum: string implements HasLabel
{
    case Contradicted = 'contradicted';
    case Copied = 'copied';
    case Language = 'language';
    case Length = 'length';
    case Retelling = 'retelling';
    case Spoiler = 'spoiler';
    case Unsupported = 'unsupported';

    public function getLabel(): string
    {
        return match ($this) {
            self::Contradicted => 'Суперечить джерелу',
            self::Copied => 'Збіг із джерелом',
            self::Language => 'Мова',
            self::Length => 'Довжина',
            self::Retelling => 'Переказ попередньої частини',
            self::Spoiler => 'Спойлер',
            self::Unsupported => 'Немає в джерелах',
        };
    }
}
