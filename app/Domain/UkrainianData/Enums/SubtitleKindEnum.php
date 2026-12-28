<?php

namespace App\Domain\UkrainianData\Enums;

enum SubtitleKindEnum: string
{
    case Full = 'full';
    case Signs = 'signs';

    public static function fromText(string $text): ?self
    {
        $text = mb_strtolower($text);

        return match (true) {
            preg_match('/повн|\bfull\b/u', $text) === 1 => self::Full,
            preg_match('/напис|надпис|форсован|\bsigns?\b|\bforced\b/u', $text) === 1 => self::Signs,
            default => null,
        };
    }
}
