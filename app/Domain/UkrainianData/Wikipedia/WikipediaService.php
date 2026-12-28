<?php

namespace App\Domain\UkrainianData\Wikipedia;

use App\Domain\UkrainianData\Enums\FactSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\RecordStore;
use App\Domain\UkrainianData\Support\SourceHttpClient;
use Closure;

/**
 * Saves the introduction and the plot of Wikipedia articles, one file per anime.
 */
class WikipediaService
{
    private const string LICENSE = 'CC BY-SA 4.0';

    public function __construct(
        private readonly SourceHttpClient $client,
        private readonly WikipediaLinkFinder $links,
        private readonly WikipediaPageParser $parser,
        private readonly RecordStore $store,
    ) {}

    /**
     * @param array<int, string> $titles Titles of all anime in the database by MAL ID
     * @param list<int> $only Collect only these MAL IDs
     * @param Closure(int, string, list<array<string, mixed>>): void|null $onSave
     *
     * @return array{saved: int, downloaded: int, errors: list<string>, stopped: string|null}
     */
    public function fetch(array $titles, array $only = [], ?int $limit = null, bool $refresh = false, ?Closure $onSave = null): array
    {
        $result = ['saved' => 0, 'downloaded' => 0, 'errors' => [], 'stopped' => null];

        try {
            $links = $this->links->find(array_keys($titles));
            $users = $this->users($links);
            $articles = $refresh ? [] : $this->savedArticles();

            foreach ($only === [] ? $links : array_intersect_key($links, array_flip($only)) as $malId => $references) {
                if ($limit !== null && $result['saved'] >= $limit) {
                    break;
                }

                $found = [];

                foreach ($references as $reference) {
                    $url = $reference['url'];

                    if (! array_key_exists($url, $articles)) {
                        $articles[$url] = $this->download($url, $result);
                    }

                    if ($articles[$url] !== null) {
                        $found[] = [...$reference, 'also_used_for' => array_values(array_diff($users[$url], [$malId])), ...$articles[$url]];
                    }
                }

                if ($found !== []) {
                    $this->store->putWiki($malId, ['mal_id' => $malId, 'title' => $titles[$malId], 'articles' => $found]);
                    $result['saved']++;
                    $onSave?->__invoke($malId, $titles[$malId], $found);
                }
            }
        } catch (SourceBlockedException|SourceRequestException $exception) {
            $result['stopped'] = $exception->getMessage();
        }

        return $result;
    }

    /**
     * @param array{saved: int, downloaded: int, errors: list<string>, stopped: string|null} $result
     *
     * @return array<string, mixed>|null
     */
    private function download(string $url, array &$result): ?array
    {
        try {
            $article = $this->parser->parse($this->client->get(FactSourceEnum::Wikipedia, $url));
            $result['downloaded']++;

            return ['license' => self::LICENSE, 'fetched_at' => now()->toIso8601String(), ...$article];
        } catch (SourceRequestException $exception) {
            $result['errors'][] = str_contains($exception->getMessage(), $url) ? $exception->getMessage() : "{$exception->getMessage()}: {$url}";

            return null;
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function savedArticles(): array
    {
        $articles = [];

        foreach ($this->store->wiki() as $file) {
            foreach ($file['articles'] as $article) {
                $articles[$article['url']] = array_diff_key($article, array_flip(['language', 'relation', 'url', 'also_used_for']));
            }
        }

        return $articles;
    }

    /**
     * @param array<int, list<array{language: string, relation: string, url: string}>> $links
     *
     * @return array<string, list<int>>
     */
    private function users(array $links): array
    {
        $users = [];

        foreach ($links as $malId => $references) {
            foreach ($references as $reference) {
                $users[$reference['url']][] = $malId;
            }
        }

        return $users;
    }
}
