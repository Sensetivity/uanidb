<?php

namespace App\Domain\UkrainianData\Support;

use Normalizer;

/**
 * Builds comparison keys. The keys are never shown: exported files keep the source spelling.
 */
class TextNormalizer
{
    private const array SEASON_PATTERNS = [
        '/\b(?:season|[сc]езон)\s*(\d{1,2})\b/iu',
        '/\b(\d{1,2})(?:st|nd|rd|th)\s+season\b/iu',
        '/\b(\d{1,2})(?:-?(?:й|ий))?\s+[сc]езон\b/iu',
    ];

    public static function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\p{Z}\x{200B}\x{FEFF}]+/u', ' ', $text));
    }

    public static function seasonIn(string $name): ?int
    {
        foreach (self::SEASON_PATTERNS as $pattern) {
            if (preg_match($pattern, $name, $match)) {
                return (int) $match[1];
            }
        }

        return null;
    }

    /**
     * Key of an anime name without season, case, punctuation, spaces and Latin accents.
     */
    public static function titleKey(string $title): string
    {
        $title = mb_strtolower(str_replace('×', 'x', self::clean($title)));
        $key = (string) preg_replace(self::SEASON_PATTERNS, ' ', $title);
        $key = (string) Normalizer::normalize($key, Normalizer::FORM_KD);
        $key = (string) preg_replace('/(?<=\p{Latin})\p{Mn}+/u', '', $key);
        $key = (string) Normalizer::normalize($key, Normalizer::FORM_KC);
        $key = (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $key);

        return $key === '' ? $title : $key;
    }

    /**
     * Key that treats texts as one translation variant when only typography differs.
     */
    public static function variantKey(string $text): string
    {
        $text = mb_strtolower(self::clean($text));
        $text = (string) preg_replace('/[«»„“”"\'’ʼ`]+/u', '', $text);
        $text = (string) preg_replace('/\s*[‐‑‒–—―-]\s*/u', '-', $text);

        return rtrim($text, '. ');
    }
}
