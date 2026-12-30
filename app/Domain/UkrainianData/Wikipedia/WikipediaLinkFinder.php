<?php

namespace App\Domain\UkrainianData\Wikipedia;

use App\Domain\UkrainianData\RecordStore;
use App\Domain\UkrainianData\Support\WikidataClient;

/**
 * Finds articles through the MyAnimeList identifiers in Wikidata, so titles are never guessed.
 * Links that Wikidata does not have are added by hand and win over its links to the same article.
 */
class WikipediaLinkFinder
{
    private const array LANGUAGES = ['en', 'uk'];
    private const string OWN_ARTICLE = '?subject wdt:P4086 ?mal .';
    private const string RELATED_ARTICLE = '?item wdt:P4086 ?mal ; (wdt:P144|wdt:P179|wdt:P361) ?subject . BIND(EXISTS { ?item wdt:P144 ?subject } AS ?isSource)';

    public function __construct(
        private readonly WikidataClient $wikidata,
        private readonly RecordStore $store,
    ) {}

    /**
     * Two requests, because Wikidata does not answer the combined query in time.
     *
     * @param list<int> $malIds
     *
     * @return array<int, list<array{language: string, relation: string, url: string, part?: string, first_episode?: int}>>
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
                    $links[(int) $row['mal']['value']][] = ['language' => $language, 'relation' => $relation, 'url' => $url];
                }
            }
        }

        foreach (array_intersect_key($this->store->wikiLinks(), array_flip($malIds)) as $malId => $manual) {
            $urls = array_column($manual, 'url');
            $links[$malId] = [...$manual, ...array_filter($links[$malId] ?? [], static fn (array $link): bool => ! in_array($link['url'], $urls, true))];
        }

        ksort($links);

        return array_map($this->closest(...), $links);
    }

    /**
     * The closest relation wins when an article is linked in several ways.
     *
     * @param array<int, array{language: string, relation: string, url: string, part?: string, first_episode?: int}> $links
     *
     * @return list<array{language: string, relation: string, url: string, part?: string, first_episode?: int}>
     */
    private function closest(array $links): array
    {
        $order = ['anime' => 0, 'source' => 1, 'franchise' => 2];

        return array_values(collect($links)
            ->sortBy(static fn (array $link): array => [$order[$link['relation']], $link['language'], $link['url']])
            ->unique('url')
            ->all());
    }

    /**
     * @param list<int> $malIds
     *
     * @return list<array<string, array{value: string}>>
     */
    private function rows(array $malIds, string $pattern): array
    {
        $ids = WikidataClient::values($malIds);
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
