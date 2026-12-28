<?php

namespace App\Services\UkrainianData\AnimeNewsNetwork;

use App\Services\UkrainianData\Exceptions\SourceRequestException;
use SimpleXMLElement;

/**
 * Reads the answer of the Anime News Network encyclopedia API.
 */
class AnnEntryParser
{
    /**
     * @return array<int, array<string, mixed>> Entries by their ANN identifiers
     */
    public function parse(string $xml): array
    {
        $document = simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($document === false || $document->getName() !== 'ann') {
            throw new SourceRequestException('Unexpected answer from Anime News Network');
        }

        $entries = [];

        foreach ($document->anime as $anime) {
            $entries[(int) $anime['id']] = $this->entry($anime);
        }

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(SimpleXMLElement $anime): array
    {
        $info = [];

        foreach ($anime->info as $element) {
            $info[(string) $element['type']][] = $element;
        }

        $episodes = [];

        foreach ($anime->episode as $episode) {
            if (isset($episode->title)) {
                $episodes[] = ['number' => (string) $episode['num'], 'titles' => $this->titles($episode->title)];
            }
        }

        $related = [];

        foreach ($anime->xpath('related-prev|related-next') ?: [] as $relation) {
            $related[] = ['relation' => (string) $relation['rel'], 'ann_id' => (int) $relation['id']];
        }

        $total = $this->texts($info['Number of episodes'] ?? [])[0] ?? '';

        return [
            'name' => (string) $anime['name'],
            'type' => (string) $anime['type'],
            'generated_at' => (string) $anime['generated-on'],
            'titles' => $this->titles([...$info['Main title'] ?? [], ...$info['Alternative title'] ?? []]),
            'genres' => $this->texts($info['Genres'] ?? []),
            'themes' => $this->texts($info['Themes'] ?? []),
            'vintage' => $this->texts($info['Vintage'] ?? []),
            'plot' => $this->texts($info['Plot Summary'] ?? [])[0] ?? null,
            'episodes_total' => ctype_digit($total) ? (int) $total : null,
            'episodes' => $episodes,
            'related' => $related,
        ];
    }

    private function text(SimpleXMLElement $element): string
    {
        return trim((string) preg_replace(['/<\/?[a-z][^>]*>/i', '/\s+/u'], ['', ' '], (string) $element));
    }

    /**
     * @param iterable<SimpleXMLElement> $elements
     *
     * @return list<string>
     */
    private function texts(iterable $elements): array
    {
        $texts = [];

        foreach ($elements as $element) {
            $texts[] = $this->text($element);
        }

        return array_values(array_filter($texts, static fn (string $text): bool => $text !== ''));
    }

    /**
     * @param iterable<SimpleXMLElement> $elements
     *
     * @return list<array{language: string, title: string}>
     */
    private function titles(iterable $elements): array
    {
        $titles = [];

        foreach ($elements as $element) {
            $titles[] = ['language' => strtolower((string) $element['lang']), 'title' => $this->text($element)];
        }

        return $titles;
    }
}
