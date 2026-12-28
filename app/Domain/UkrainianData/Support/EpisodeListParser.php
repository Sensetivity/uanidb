<?php

namespace App\Domain\UkrainianData\Support;

use App\Domain\UkrainianData\Dto\EpisodeTitle;

/**
 * Reads episode titles from lines like "01. Назва" and "Серія 73 - Назва".
 */
class EpisodeListParser
{
    private const string EPISODE = '/^(?:серія|епізод|episode|ep\.?)?\s*[#№]?\s*(\d{1,4})\s*(?:серія|епізод)?\s*(?:\(\d+\)\s*)?(?:[.):|–—-]+\s*|(?<=\d\d)\s+(?=[\p{Lu}«"“]))(.*\p{L}.*|\d.*)$/iu';
    private const string RANGE = '/^\d+\s*[-–—]\s*\d+\.?\s*(?:$|\(|(?:сер\p{L}*|епіз\p{L}*|з|із|из)(?!\p{L}))/iu';
    private const string SEASON = '/^(?:(?:[сc]езон|season)\s*(\d{1,2})|(\d{1,2})\s*(?:-?й)?\s+(?:[сc]езон|season))(?!\d)\s*(?:$|[(\[:.]|[-–—]\s*(?!\d))(?!.*(?:скрін|media|знімк))/iu';
    private const string SEVERAL = '/^(\d{1,4})[-–—](\d{1,4})\s*[.:)|–—-]\s*(\p{L}.*)$/u';
    private const string TIME = '/^\d{1,2}(?::\d{2}){1,2}\s*(?:хв\.?)?$/u';

    /**
     * @param list<string> $lines
     *
     * @return list<EpisodeTitle>
     */
    public static function parse(array $lines, ?int $season): array
    {
        $episodes = [];

        foreach ($lines as $line) {
            if (($heading = self::season($line)) !== null) {
                $season = $heading;

                continue;
            }

            if (preg_match(self::SEVERAL, $line, $match)) {
                foreach ((int) $match[2] - (int) $match[1] <= 3 ? range((int) $match[1], (int) $match[2]) : [] as $number) {
                    $episodes["{$season}:{$number}"] ??= new EpisodeTitle($season, $number, trim($match[3]));
                }

                continue;
            }

            if (preg_match(self::RANGE, $line) || ! preg_match(self::EPISODE, $line, $match) || preg_match(self::TIME, trim($match[2]))) {
                continue;
            }

            $number = (int) $match[1];
            $episodes["{$season}:{$number}"] ??= new EpisodeTitle($season, $number, trim($match[2]));
        }

        return array_values($episodes);
    }

    public static function season(string $heading): ?int
    {
        return preg_match(self::SEASON, trim($heading), $match) ? (int) ($match[2] ?? $match[1]) : null;
    }
}
