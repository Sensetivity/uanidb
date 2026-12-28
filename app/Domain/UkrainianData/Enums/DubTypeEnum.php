<?php

namespace App\Domain\UkrainianData\Enums;

enum DubTypeEnum: string
{
    case Dubbed = 'dubbed';
    case MultiVoice = 'multi_voice';
    case Original = 'original';
    case SingleVoice = 'single_voice';
    case TwoVoice = 'two_voice';

    public static function fromText(string $text): ?self
    {
        $text = mb_strtolower($text);

        return match (true) {
            str_contains($text, 'ориг') => self::Original,
            str_contains($text, 'дубл') => self::Dubbed,
            str_contains($text, 'багатоголос') => self::MultiVoice,
            str_contains($text, 'двоголос'), str_contains($text, 'двухголос') => self::TwoVoice,
            str_contains($text, 'одноголос') => self::SingleVoice,
            default => null,
        };
    }
}
