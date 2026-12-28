<?php

namespace App\Integrations\Jikan;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeTitleDto;
use App\Domain\AnimeImport\Dto\ExternalLinkDto;
use App\Domain\AnimeImport\Dto\MalEntryDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeEntryDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeGroupDto;
use App\Domain\AnimeImport\Enums\MalEntryTypeEnum;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleLanguageEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use Carbon\Carbon;

final class JikanAnimeMapper
{
    /**
     * Create from an array.
     *
     * @param array<string, mixed> $data
     */
    public function map(array $data): AnimeDto
    {
        return new AnimeDto(
            malId: $data['mal_id'] ?? 0,
            title: $data['title'] ?? '',
            type: self::mapAnimeType($data['type'] ?? null),
            synopsis: $data['synopsis'] ?? null,
            episodeCount: $data['episodes'] ?? null,
            status: isset($data['status']) ? AnimeStatusEnum::fromString($data['status']) : null,
            airedFrom: isset($data['aired']['from']) ? Carbon::parse($data['aired']['from']) : null,
            airedTo: isset($data['aired']['to']) ? Carbon::parse($data['aired']['to']) : null,
            airedString: $data['aired_string'] ?? null,
            airedUnknown: $data['aired_unknown'] ?? null,
            broadcast: $data['broadcast'] ?? null,
            sourceType: isset($data['source']) ? SourceTypeEnum::fromString($data['source']) : null,
            duration: isset($data['duration']) ? self::parseDuration($data['duration']) : null,
            rating: isset($data['rating']) ? AnimeRatingEnum::fromString($data['rating']) : null,
            score: $data['score'] ?? null,
            rank: $data['rank'] ?? null,
            popularity: $data['popularity'] ?? null,
            imageUrl: $data['images']['jpg']['large_image_url'] ?? null,
            season: $data['season'] ?? null,
            year: isset($data['year']) ? (int) $data['year'] : null,
            titles: self::mapTitles($data['titles'] ?? []),
            genres: self::mapMalEntries($data['genres'] ?? []),
            themes: self::mapMalEntries($data['themes'] ?? []),
            studios: self::mapMalEntries($data['studios'] ?? []),
            producers: self::mapMalEntries($data['producers'] ?? []),
            licensors: self::mapMalEntries($data['licensors'] ?? []),
            relatedAnime: self::mapRelations($data['relations'] ?? []),
            externalLinks: self::mapExternalLinks($data['external'] ?? []),
        );
    }

    private static function mapAnimeType(?string $type): AnimeTypeEnum
    {
        if ($type === null) {
            return AnimeTypeEnum::UNKNOWN;
        }

        return AnimeTypeEnum::fromString(strtolower($type));
    }

    /**
     * @param array<array{name?: string, url?: string}> $links
     * @return list<ExternalLinkDto>
     */
    private static function mapExternalLinks(array $links): array
    {
        return array_values(collect($links)
            ->reject(static fn (array $link): bool => empty($link['url']))
            ->map(static fn (array $link): ExternalLinkDto => new ExternalLinkDto(
                name: $link['name'] ?? '',
                url: $link['url'],
            ))
            ->all());
    }

    /**
     * @param array<array{mal_id?: int, name?: string}> $entries
     * @return list<MalEntryDto>
     */
    private static function mapMalEntries(array $entries): array
    {
        return array_values(collect($entries)
            ->map(static fn (array $entry): MalEntryDto => new MalEntryDto(
                malId: $entry['mal_id'] ?? 0,
                name: $entry['name'] ?? '',
            ))
            ->all());
    }

    /**
     * @param array<array<string, mixed>> $entries
     * @return list<RelatedAnimeEntryDto>
     */
    private static function mapRelatedEntries(array $entries): array
    {
        return array_values(collect($entries)
            ->map(static function (array $entry): ?RelatedAnimeEntryDto {
                $type = MalEntryTypeEnum::tryFrom($entry['type'] ?? '');

                return $type ? new RelatedAnimeEntryDto(
                    malId: $entry['mal_id'] ?? 0,
                    type: $type,
                    name: $entry['name'] ?? '',
                ) : null;
            })
            ->filter()
            ->all());
    }

    /**
     * @param array<array{relation?: string, entry?: array<array<string, mixed>>}> $relations
     * @return list<RelatedAnimeGroupDto>
     */
    private static function mapRelations(array $relations): array
    {
        return array_values(collect($relations)
            ->map(static function (array $group): ?RelatedAnimeGroupDto {
                $relation = AnimeRelationEnum::fromString(strtolower(trim($group['relation'] ?? '')));

                return $relation ? new RelatedAnimeGroupDto($relation, self::mapRelatedEntries($group['entry'] ?? [])) : null;
            })
            ->filter()
            ->all());
    }

    /**
     * The default title is stored in the anime itself.
     *
     * @param array<array{type?: string, title?: string}> $titles
     * @return list<AnimeTitleDto>
     */
    private static function mapTitles(array $titles): array
    {
        return array_values(collect($titles)
            ->reject(static fn (array $title): bool => ($title['type'] ?? 'Default') === 'Default')
            ->map(static function (array $title): ?AnimeTitleDto {
                $language = AnimeTitleLanguageEnum::fromString($title['type']);

                return $language ? new AnimeTitleDto(language: $language, title: $title['title'] ?? '') : null;
            })
            ->filter()
            ->all());
    }

    /**
     * Parse duration string to minutes.
     */
    private static function parseDuration(string $duration): ?int
    {
        preg_match('/(\d+)\s*hr/i', $duration, $hours);
        preg_match('/(\d+)\s*min/i', $duration, $minutes);

        $totalMinutes = 0;
        if (!empty($hours[1])) {
            $totalMinutes += (int)$hours[1] * 60;
        }
        if (!empty($minutes[1])) {
            $totalMinutes += (int)$minutes[1];
        }

        return $totalMinutes ?: null;
    }
}
