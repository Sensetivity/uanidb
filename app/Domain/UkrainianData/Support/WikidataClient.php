<?php

namespace App\Domain\UkrainianData\Support;

use App\Domain\UkrainianData\Enums\FactSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;

class WikidataClient
{
    private const string URL = 'https://query.wikidata.org/sparql';

    public function __construct(private readonly SourceHttpClient $client) {}

    /**
     * @return list<array<string, array{value: string}>>
     */
    public function query(string $sparql): array
    {
        $answer = json_decode($this->client->post(FactSourceEnum::Wikidata, self::URL, ['query' => $sparql, 'format' => 'json']), true);

        return is_array($answer) && is_array($answer['results']['bindings'] ?? null)
            ? array_values($answer['results']['bindings'])
            : throw new SourceRequestException('Unexpected answer from Wikidata');
    }

    /**
     * External identifiers are strings in Wikidata, so a VALUES list needs quotes.
     *
     * @param list<int> $ids
     */
    public static function values(array $ids): string
    {
        return '"' . implode('" "', $ids) . '"';
    }
}
