<?php

namespace App\Contracts\Services\UkrainianData;

/**
 * The WordPress API of the Glass Moon site, whatever HTTP client sends the requests.
 *
 * Every method throws SourceBlockedException when the site refuses, and SourceRequestException when it does not answer properly.
 */
interface GlassMoonApi
{
    public const string FILMS = 'anime-films';
    public const string SERIES = 'all-anime';

    /**
     * @return array<string, int> Identifiers of the anime categories by their slugs
     */
    public function categories(): array;

    /**
     * @param int|string $idOrSlug A number is an identifier, a string is a slug
     *
     * @return array<string, mixed>|null Null when there is no such page
     */
    public function page(int|string $idOrSlug): ?array;

    /**
     * @param list<int> $categoryIds
     *
     * @return iterable<array<string, mixed>>
     */
    public function pages(array $categoryIds, ?string $search = null): iterable;
}
