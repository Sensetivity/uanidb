<?php

namespace App\Services\UkrainianData\Wikipedia;

use App\Services\UkrainianData\Support\WikidataClient;

/**
 * Finds articles through the MyAnimeList identifiers in Wikidata, so titles are never guessed.
 */
class WikipediaLinkFinder
{
    private const LANGUAGES = ['en', 'uk'];
    private const OWN_ARTICLE = '?subject wdt:P4086 ?mal .';
    private const RELATED_ARTICLE = '?item wdt:P4086 ?mal ; (wdt:P144|wdt:P179|wdt:P361) ?subject . BIND(EXISTS { ?item wdt:P144 ?subject } AS ?isSource)';

    public function __construct(private readonly WikidataClient $wikidata) {}

    /**
     * Two requests, because Wikidata does not answer the combined query in time.
     *
     * @param list<int> $malIds
     *
     * @return array<int, list<array{language: string, relation: string, url: string}>>
     */
    public function find(array $malIds): array
    {
        if ($malIds === []) {
            return [];
        }

        $links = [];

        foreach ([...$this->rows($malIds, self::OWN_ARTICLE), ...$this->rows($malIds, self::RELATED_ARTICLE)] as $row) {
            $relation = match ($row['isSource']['value'] ?? null) {
                null => 'anime',
                'true' => 'source',
                default => 'franchise',
            };

            foreach (self::LANGUAGES as $language) {
                if ($url = $row[$language]['value'] ?? null) {
                    $links[(int) $row['mal']['value']]["{$relation} {$url}"] = ['language' => $language, 'relation' => $relation, 'url' => $url];
                }
            }
        }

        ksort($links);

        return array_map($this->closest(...), $links);
    }

    /**
     * The closest relation wins when an article is linked in several ways.
     *
     * @param array<string, array{language: string, relation: string, url: string}> $links
     *
     * @return list<array{language: string, relation: string, url: string}>
     */
    private function closest(array $links): array
    {
        $order = ['anime' => 0, 'source' => 1, 'franchise' => 2];
        uasort($links, static fn (array $first, array $second): int => [$order[$first['relation']], $first['language'], $first['url']] <=> [$order[$second['relation']], $second['language'], $second['url']]);
        $closest = [];

        foreach ($links as $link) {
            $closest[$link['url']] ??= $link;
        }

        return array_values($closest);
    }

    /**
     * @param list<int> $malIds
     *
     * @return list<array<string, array{value: string}>>
     */
    private function rows(array $malIds, string $pattern): array
    {
        $ids = '"' . implode('" "', $malIds) . '"';
        $variables = $pattern === self::RELATED_ARTICLE ? '?mal ?isSource ?uk ?en' : '?mal ?uk ?en';

        return $this->wikidata->query(<<<SPARQL
            SELECT DISTINCT {$variables} WHERE {
              VALUES ?mal { {$ids} }
              {$pattern}
              OPTIONAL { ?uk schema:about ?subject ; schema:isPartOf <https://uk.wikipedia.org/> }
              OPTIONAL { ?en schema:about ?subject ; schema:isPartOf <https://en.wikipedia.org/> }
            }
            SPARQL);
    }
}
