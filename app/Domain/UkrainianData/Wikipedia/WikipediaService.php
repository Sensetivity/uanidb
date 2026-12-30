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
    private const int OPENING_EPISODES = 3;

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
            $owners = array_count_values(array_column(array_filter(array_merge(...$links), static fn (array $link): bool => $link['relation'] === 'anime'), 'url'));
            $articles = $refresh ? [] : $this->savedArticles();
            $pages = [];

            foreach ($only === [] ? $links : array_intersect_key($links, array_flip($only)) as $malId => $references) {
                if ($limit !== null && $result['saved'] >= $limit) {
                    break;
                }

                $found = [];

                foreach ($references as $reference) {
                    $url = $reference['url'];
                    $key = $this->key($reference);

                    if (! array_key_exists($key, $articles)) {
                        if (! array_key_exists($url, $pages)) {
                            $pages[$url] = $this->download($url, $result);
                        }

                        $articles[$key] = $pages[$url] === null ? null : $this->article($pages[$url], $reference, ($owners[$url] ?? 0) > 1, $result);
                    }

                    if ($articles[$key] !== null) {
                        $found[] = [...$reference, 'also_used_for' => array_values(array_diff($users[$this->textKey($reference)], [$malId])), ...$articles[$key]];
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
     * An article about several films keeps only the plot of the chosen one,
     * and an article about a season without a plot section gets the summaries of its episodes.
     *
     * @param array<string, mixed> $page
     * @param array{language: string, relation: string, url: string, part?: string, first_episode?: int} $reference
     * @param array{saved: int, downloaded: int, errors: list<string>, stopped: string|null} $result
     *
     * @return array<string, mixed>|null
     */
    private function article(array $page, array $reference, bool $isShared, array &$result): ?array
    {
        $article = array_diff_key($page, ['parts' => true]);

        if (! isset($reference['part'])) {
            return $this->withEpisodes($article, $page['parts'], $reference, $isShared, $result);
        }

        $part = array_find($page['parts'], static fn (array $part): bool => $part['title'] === $reference['part']);

        if ($part === null) {
            $result['errors'][] = "No part \"{$reference['part']}\" in the article: {$reference['url']}";

            return null;
        }

        return [...$article, 'plot_opening' => $part['opening'], 'plot' => [['heading' => $part['title'], 'text' => $part['text']]]];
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
     * The same page is saved differently for its own anime, which gets the episodes, and for the others.
     *
     * @param array<string, mixed> $reference
     */
    private function key(array $reference): string
    {
        return implode('#', [$this->textKey($reference), $reference['first_episode'] ?? '', $reference['relation'] === 'anime' ? 'own' : '']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function savedArticles(): array
    {
        $articles = [];

        foreach ($this->store->wiki() as $file) {
            foreach ($file['articles'] as $article) {
                $articles[$this->key($article)] = array_diff_key($article, array_flip(['language', 'relation', 'url', 'part', 'first_episode', 'also_used_for']));
            }
        }

        return $articles;
    }

    /**
     * Parts of one article are different texts.
     *
     * @param array<string, mixed> $reference
     */
    private function textKey(array $reference): string
    {
        return $reference['url'] . (isset($reference['part']) ? "#{$reference['part']}" : '');
    }

    /**
     * @param array<int, list<array{language: string, relation: string, url: string, part?: string, first_episode?: int}>> $links
     *
     * @return array<string, list<int>> MAL IDs by the key of a text
     */
    private function users(array $links): array
    {
        $users = [];

        foreach ($links as $malId => $references) {
            foreach ($references as $reference) {
                $users[$this->textKey($reference)][] = $malId;
            }
        }

        return $users;
    }

    /**
     * Articles about a season often keep the plot only in the table of episodes. When several anime share the article,
     * nobody knows which episodes belong to which anime until a manual link names the first one.
     *
     * @param array<string, mixed> $article
     * @param list<array{title: string, opening: string, text: string}> $parts
     * @param array{language: string, relation: string, url: string, part?: string, first_episode?: int} $reference
     * @param array{saved: int, downloaded: int, errors: list<string>, stopped: string|null} $result
     *
     * @return array<string, mixed>
     */
    private function withEpisodes(array $article, array $parts, array $reference, bool $isShared, array &$result): array
    {
        $first = $reference['first_episode'] ?? ($isShared ? null : 1);

        if ($first === null || $reference['relation'] !== 'anime' || filled($article['plot_opening'])) {
            return $article;
        }

        $episodes = array_slice($parts, $first - 1);

        if ($episodes === []) {
            if (isset($reference['first_episode'])) {
                $result['errors'][] = "No episode {$first} in the article: {$reference['url']}";
            }

            return $article;
        }

        return [
            ...$article,
            'plot_from' => 'episodes',
            'plot_opening' => implode("\n", array_column(array_slice($episodes, 0, self::OPENING_EPISODES), 'opening')),
            'plot' => array_map(static fn (array $episode): array => ['heading' => $episode['title'], 'text' => $episode['text']], $episodes),
        ];
    }
}
