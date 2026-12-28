<?php

namespace App\Domain\UkrainianData\Support;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\ParsedTitle;

/**
 * Splits titles like "Назва (Сезон 1; серії 01-12 з 24) / Name (Season 1) (2026) WEB-DL 1080p Ukr/Jap".
 */
class TitleParser
{
    private const string EPISODE_RANGE = '/(\d{1,4})(?:\s*[-–]\s*(\d{1,4}))?\s*(?:з|із|из)\s*([\d]+(?:\s*[-–]\s*[xхXХ?]+)?|[xхXХ?]+)/u';
    private const string SEASON_LIST = '(?:\d{1,2}\s*[-–]\s*\d{1,2}(?!\d)|\d{1,2}(?!\d)(?:\s*,\s*\d{1,2}(?!\d)(?!\s*[-–]\s*\d))*)';
    private const string TECHNICAL_WORDS = '/\b(?:BD-?Rip|BD-?Remux|BD-DVDRip|Blu-?Ray|DVD-?Rip|DVD\d?|WEB-?DL(?:-?Rip)?|WEB-?Rip|HDTV(?:Rip)?|HD-?Rip|TV-?Rip|SAT-?Rip|VHS-?Rip|\d{3,4}[pр])\b/iu';
    private const string YEARS = '[(\[]((?:19|20)\d{2})(?:\s*[-–]\s*((?:19|20)\d{2}))?[)\]]';

    public function parse(string $title): ParsedTitle
    {
        $title = TextNormalizer::clean($title);

        if (! str_contains($title, ' ')) {
            $title = str_replace('_', ' ', $title);
        }

        $seasons = $this->seasons($title);
        [$available, $total] = $this->episodes($title);
        $years = preg_match('/' . self::YEARS . '/u', $title, $match) ? [(int) $match[1], (int) ($match[2] ?? $match[1])] : [null, null];
        $heading = $this->heading($title);
        [$ukrainian, $original] = $this->names($heading);

        return new ParsedTitle(
            titlesUk: $ukrainian,
            titlesOriginal: $original,
            yearFrom: $years[0],
            yearTo: $years[1],
            seasons: $seasons,
            episodesAvailable: $available,
            episodesTotal: $total,
            type: $this->type($heading, $seasons),
        );
    }

    /**
     * @return array{int|null, int|null}
     */
    private function episodes(string $title): array
    {
        if (! preg_match(self::EPISODE_RANGE, $title, $match)) {
            return [null, null];
        }

        $first = (int) $match[1];
        $last = $match[2] === '' ? null : (int) $match[2];

        return [
            $last === null ? $first : max(0, $last - $first + 1),
            ctype_digit($match[3]) ? (int) $match[3] : null,
        ];
    }

    /**
     * The part of the title before the year and technical words, without season and episode notes.
     */
    private function heading(string $title): string
    {
        $title = (string) preg_replace('#' . self::YEARS . '(?=\s*[/|])#u', ' ', $title);
        $title = preg_split('/' . self::YEARS . '/u', $title, 2)[0] ?? $title;
        $title = preg_split(self::TECHNICAL_WORDS, $title, 2)[0] ?? $title;

        return (string) preg_replace_callback(
            '/[(\[]([^()\[\]]*)[)\]]/u',
            static fn (array $group): string => preg_match('/[сc]езон|season|[сc]ері|епізод|^\s*[\d\s,–-]+(?:\s*(?:з|із|из)\s*\S+)?\s*$/iu', $group[1]) ? ' ' : $group[0],
            $title,
        );
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private function names(string $heading): array
    {
        $heading = (string) preg_replace('/\[[^\]]*(?:\]|$)/u', ' ', $heading);
        $parts = array_map(TextNormalizer::clean(...), preg_split('#\s+[/|]\s*|\s*[/|]\s+|(?<=[\p{Cyrillic}.!?»])/(?=\p{Latin})#u', $heading) ?: []);
        $parts = array_values(array_unique(array_filter($parts, static fn (string $part): bool => $part !== '')));
        $isUkrainian = static fn (string $part): bool => preg_match('/\p{Cyrillic}/u', $part) === 1;
        $ukrainian = array_values(array_filter($parts, $isUkrainian));
        $original = array_values(array_filter($parts, static fn (string $part): bool => ! $isUkrainian($part)));

        if ($ukrainian === [] && count($original) > 1) {
            $ukrainian[] = array_shift($original);
        }

        return [$ukrainian, $original];
    }

    /**
     * @return list<int>
     */
    private function numbers(string $list): array
    {
        $range = array_map(intval(...), preg_split('/\s*[-–]\s*/u', $list) ?: []);

        return count($range) === 2 ? range($range[0], $range[1]) : array_map(intval(...), explode(',', $list));
    }

    /**
     * Read "1, 2 сезони", "3 сезони" (a count) and "Зона 88, 2 сезон" (88 belongs to the name).
     *
     * @return list<int>
     */
    private function numbersBefore(string $list, string $word): array
    {
        $numbers = $this->numbers($list);
        $isAscending = $numbers === array_values(array_unique($numbers)) && $numbers === collect($numbers)->sort()->values()->all();

        if (count($numbers) === 1 && $numbers[0] > 1 && preg_match('/^(?:[сc]езон(?:и|ів)|seasons)$/iu', $word)) {
            return range(1, $numbers[0]);
        }

        return $isAscending ? $numbers : [$numbers[count($numbers) - 1]];
    }

    /**
     * @return list<int>
     */
    private function seasons(string $title): array
    {
        $title = (string) preg_replace(self::EPISODE_RANGE, ' ', $title);
        $title = (string) preg_replace('/[сc]ері[їяй]\s*\d+(?:\s*[-–]\s*\d+)?/iu', ' ', $title);
        $title = (string) preg_replace('/(?<![сc]езон\s)\b\d+(?:\s*[-–]\s*\d+)?\s*(?:[сc]ері|епізод)\p{L}*/iu', ' ', $title);
        $list = self::SEASON_LIST;
        preg_match_all("/(?:[сc]езони?|seasons?)\s*(?<after>{$list})|\b(?<before>{$list})(?:st|nd|rd|th|-?й|-?ий)?\s+(?<word>[сc]езон\p{L}*|seasons?)/iu", $title, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $seasons = [];

        foreach ($matches as $match) {
            array_push($seasons, ...($match['after'] !== null ? $this->numbers($match['after']) : $this->numbersBefore((string) $match['before'], (string) $match['word'])));
        }

        $seasons = array_values(array_unique(array_filter($seasons)));
        sort($seasons);

        return $seasons;
    }

    /**
     * @param list<int> $seasons
     */
    private function type(string $name, array $seasons): ?AnimeTypeEnum
    {
        return match (true) {
            preg_match('/\b(?:OVA|OAV|ОВА)\b/iu', $name) === 1 => AnimeTypeEnum::OVA,
            preg_match('/\b(?:ONA|ОНА)\b/u', $name) === 1 => AnimeTypeEnum::ONA,
            preg_match('/\b(?:movie|gekijou-?ban|фільм)\b/iu', $name) === 1 => AnimeTypeEnum::MOVIE,
            preg_match('/\b(?:specials?|спешл\w*|спецвипуск\w*)\b/iu', $name) === 1 => AnimeTypeEnum::SPECIAL,
            $seasons !== [] => AnimeTypeEnum::TV,
            default => null,
        };
    }
}
