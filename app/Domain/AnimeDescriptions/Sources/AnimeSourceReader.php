<?php

namespace App\Domain\AnimeDescriptions\Sources;

use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionSourceEnum;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\RecordStore;
use App\Models\Anime;

/**
 * Collects the texts that say what an anime is about. Records without a plot are not sources.
 */
class AnimeSourceReader
{
    public function __construct(private readonly RecordStore $store) {}

    public function count(Anime $anime): int
    {
        return array_sum($this->countFiles($anime)) + (filled($anime->synopsis) ? 1 : 0);
    }

    /**
     * Wikipedia and Anime News Network count once, however many articles they have.
     *
     * @return array{ukrainian: int, wikipedia: int, ann: int}
     */
    public function countFiles(Anime $anime): array
    {
        return [
            'ukrainian' => count($this->ukrainian($anime->mal_id)),
            'wikipedia' => min(1, count($this->wikipedia($anime->mal_id))),
            'ann' => min(1, count($this->ann($anime->mal_id))),
        ];
    }

    /**
     * @return list<SourceText>
     */
    public function read(Anime $anime): array
    {
        $mal = filled($anime->synopsis)
            ? [new SourceText(DescriptionSourceEnum::Mal, 'en', 'MyAnimeList', "https://myanimelist.net/anime/{$anime->mal_id}", $anime->synopsis)]
            : [];

        return [...$this->ukrainian($anime->mal_id), ...$mal, ...$this->wikipedia($anime->mal_id), ...$this->ann($anime->mal_id)];
    }

    /**
     * @return list<SourceText>
     */
    private function ann(int $malId): array
    {
        $sources = [];

        foreach ($this->store->annByMalId($malId)['entries'] ?? [] as $entry) {
            if (filled($entry['plot'] ?? null)) {
                $sources[] = new SourceText(
                    DescriptionSourceEnum::Ann,
                    'en',
                    'Anime News Network',
                    $entry['url'],
                    $entry['plot'],
                    alsoUsedFor: $entry['also_used_for'] ?? [],
                );
            }
        }

        return $sources;
    }

    private function siteName(string $recordId): string
    {
        return match (UkDataSourceEnum::tryFrom(strstr($recordId, '-', true) ?: '')) {
            UkDataSourceEnum::AniTube => 'AniTube',
            UkDataSourceEnum::GlassMoon => 'Glass Moon',
            UkDataSourceEnum::Toloka => 'Гуртом',
            null => $recordId,
        };
    }

    /**
     * @return list<SourceText>
     */
    private function ukrainian(int $malId): array
    {
        $entry = $this->store->animeByMalId($malId) ?? [];
        $urls = array_column($entry['releases'] ?? [], 'url', 'record');
        $sources = [];

        foreach ($entry['descriptions_uk'] ?? [] as $description) {
            $record = (string) ($description['sources'][0] ?? '');
            $sources[] = new SourceText(
                DescriptionSourceEnum::Ukrainian,
                'uk',
                $this->siteName($record),
                $urls[$record] ?? null,
                $description['text'],
            );
        }

        return $sources;
    }

    /**
     * The full plot has spoilers, so only its opening is taken. An introduction tells about the whole series,
     * so the plot of a single film or of the first episodes needs a label.
     *
     * @return list<SourceText>
     */
    private function wikipedia(int $malId): array
    {
        $sources = [];

        foreach ($this->store->wikiByMalId($malId)['articles'] ?? [] as $article) {
            if (filled($article['plot_opening'] ?? null)) {
                $label = match (true) {
                    isset($article['part']) => "Plot of this very anime, \"{$article['part']}\" (opening):\n",
                    ($article['plot_from'] ?? null) === 'episodes' => "First episodes of this very anime (openings):\n",
                    default => '',
                };
                $sources[] = new SourceText(
                    DescriptionSourceEnum::Wikipedia,
                    $article['language'],
                    'Вікіпедія',
                    $article['url'],
                    trim(($article['intro'] ?? '') . "\n\n{$label}{$article['plot_opening']}"),
                    $article['relation'] ?? null,
                    $article['also_used_for'] ?? [],
                );
            }
        }

        return $sources;
    }
}
