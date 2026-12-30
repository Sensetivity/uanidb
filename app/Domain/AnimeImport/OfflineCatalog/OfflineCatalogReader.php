<?php

namespace App\Domain\AnimeImport\OfflineCatalog;

use App\Domain\AnimeImport\Dto\CatalogEntryDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use Generator;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Reads the JSON Lines file of the anime-offline-database project one line at a time.
 */
class OfflineCatalogReader
{
    /**
     * @return Generator<int, CatalogEntryDto|string> An anime, or what is wrong with the line, by line number
     */
    public function read(string $path): Generator
    {
        $file = is_file($path) ? fopen($path, 'r') : false;
        if ($file === false) {
            throw new RuntimeException("Cannot read {$path}");
        }

        try {
            for ($number = 1; ($line = fgets($file)) !== false; $number++) {
                // The first line describes the file itself.
                if ($number === 1 || trim($line) === '') {
                    continue;
                }

                try {
                    $entry = $this->parse((array) json_decode($line, true, flags: JSON_THROW_ON_ERROR));
                } catch (Throwable $exception) {
                    // A wrong shape of one line must not hide the rest of the file.
                    $entry = $exception->getMessage();
                }

                yield $number => $entry;
            }
        } finally {
            fclose($file);
        }
    }

    /** @param array<array-key, mixed> $data */
    private function duration(array $data): ?int
    {
        if (($data['duration']['unit'] ?? null) !== 'SECONDS') {
            return null;
        }

        return intdiv((int) $data['duration']['value'], 60) ?: null;
    }

    /** @param array<array-key, mixed> $data */
    private function parse(array $data): CatalogEntryDto
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new UnexpectedValueException('No title');
        }

        $malIds = $externalIds = [];
        foreach ($data['sources'] ?? [] as $url) {
            if (preg_match('~^https?://myanimelist\.net/anime/(\d+)~', $url, $matches)) {
                $malIds[] = (int) $matches[1];
            } elseif ($externalId = AnimeExternalSiteEnum::match($url)) {
                $externalIds[] = $externalId;
            }
        }

        $season = $this->season($data);
        $picture = (string) ($data['picture'] ?? '');

        return new CatalogEntryDto(
            malIds: $malIds,
            title: $title,
            type: $this->type($data),
            status: $this->status($data),
            episodeCount: (int) ($data['episodes'] ?? 0) ?: null,
            duration: $this->duration($data),
            imageUrl: str_starts_with($picture, 'https://cdn.myanimelist.net/') ? $picture : null,
            season: $season,
            year: $season ? (int) $data['animeSeason']['year'] : null,
            externalIds: $externalIds,
            synonyms: array_values($data['synonyms'] ?? []),
            score: isset($data['score']['median']) ? (float) $data['score']['median'] : null,
            isHentai: in_array('hentai', $data['tags'] ?? [], true),
        );
    }

    /** @param array<array-key, mixed> $data */
    private function season(array $data): ?SeasonOfYearEnum
    {
        if (empty($data['animeSeason']['year'])) {
            return null;
        }

        return match ($data['animeSeason']['season'] ?? null) {
            'WINTER' => SeasonOfYearEnum::Winter,
            'SPRING' => SeasonOfYearEnum::Spring,
            'SUMMER' => SeasonOfYearEnum::Summer,
            'FALL' => SeasonOfYearEnum::Fall,
            default => null,
        };
    }

    /** @param array<array-key, mixed> $data */
    private function status(array $data): ?AnimeStatusEnum
    {
        $status = $data['status'] ?? 'UNKNOWN';

        return match ($status) {
            'FINISHED' => AnimeStatusEnum::FINISHED,
            'ONGOING' => AnimeStatusEnum::AIRING,
            'UPCOMING' => AnimeStatusEnum::NOT_YET_AIRED,
            'UNKNOWN' => null,
            default => throw new UnexpectedValueException("Unknown status: {$status}"),
        };
    }

    /** @param array<array-key, mixed> $data */
    private function type(array $data): AnimeTypeEnum
    {
        $type = $data['type'] ?? 'UNKNOWN';

        return match ($type) {
            'TV' => AnimeTypeEnum::TV,
            'MOVIE' => AnimeTypeEnum::MOVIE,
            'OVA' => AnimeTypeEnum::OVA,
            'ONA' => AnimeTypeEnum::ONA,
            'SPECIAL' => AnimeTypeEnum::SPECIAL,
            'UNKNOWN' => AnimeTypeEnum::UNKNOWN,
            default => throw new UnexpectedValueException("Unknown type: {$type}"),
        };
    }
}
