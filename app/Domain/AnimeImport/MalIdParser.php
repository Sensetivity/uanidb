<?php

namespace App\Domain\AnimeImport;

final class MalIdParser
{
    private const int MAX_MAL_ID = 4294967295;

    public static function parse(string $input): ?int
    {
        $input = trim($input);

        if (preg_match('~^(?:https?://)?(?:www\.)?myanimelist\.net/anime(?:/|\.php\?id=)(\d+)(?:[/?#&].*)?$~i', $input, $matches)) {
            $input = $matches[1];
        }

        $malId = ctype_digit($input) ? (int) $input : 0;

        return $malId > 0 && $malId <= self::MAX_MAL_ID ? $malId : null;
    }

    /** @return array{list<int>, list<string>} */
    public static function parseEntries(string $input): array
    {
        [$rejected, $accepted] = collect(preg_split('/[\s,;]+/u', $input, flags: PREG_SPLIT_NO_EMPTY) ?: [])
            ->partition(static fn (string $entry): bool => self::parse($entry) === null);

        return [
            array_values($accepted->map(static fn (string $entry): int => (int) self::parse($entry))->uniqueStrict()->all()),
            array_values($rejected->all()),
        ];
    }
}
