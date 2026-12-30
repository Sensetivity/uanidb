<?php

namespace App\Domain\AnimeDescriptions\Actions;

use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Enums\FactPartEnum;
use App\Domain\AnimeDescriptions\Files\TaskFiles;
use App\Domain\AnimeDescriptions\Franchise\FranchiseFinder;
use App\Domain\AnimeDescriptions\Franchise\NameGlossary;
use App\Domain\AnimeDescriptions\Franchise\PreviousTexts;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\UkrainianData\RecordStore;
use App\Models\Anime;
use App\Models\AnimeDescription;

class StartDescriptionAction
{
    public function __construct(
        private readonly TaskFiles $files,
        private readonly RecordStore $store,
        private readonly FranchiseFinder $franchise,
        private readonly NameGlossary $glossary,
        private readonly PreviousTexts $previousTexts,
    ) {}

    /**
     * @return array{dir: string, needs_facts: bool}
     */
    public function handle(AnimeDescription $description): array
    {
        DescriptionState::move($description, DescriptionStatusEnum::InProgress, ['stage' => null, 'failure_reason' => null]);

        $directory = $this->files->create($description);
        $task = $this->task($description);
        $this->files->write($directory, 'task.json', $task);
        // The session that calls the writer reads this file, so that the sources never reach the writer.
        $this->files->write($directory, 'brief.json', array_diff_key($task, ['sources' => true]));

        if ($description->facts !== null) {
            $this->files->write($directory, 'facts.json', [
                // Facts saved before they were divided have no part.
                'facts' => array_map(static fn (array $fact): array => [
                    'text' => $fact['text'],
                    'part' => $fact['part'] ?? FactPartEnum::New->value,
                    'sources' => $fact['sources'],
                ], $description->facts),
                'spoilers' => [],
                'names' => $description->names ?? [],
                'conflicts' => $description->conflicts ?? [],
                'enough' => true,
                'missing' => '',
            ]);
        }

        return ['dir' => "storage/app/{$directory}", 'needs_facts' => $description->facts === null];
    }

    /**
     * @return array<string, mixed>
     */
    private function task(AnimeDescription $description): array
    {
        $anime = $description->anime;
        $collected = $this->store->animeByMalId($anime->mal_id) ?? [];
        $sources = [];

        foreach ($description->sources as $index => $source) {
            $sources[] = ['number' => $index + 1, ...$source];
        }

        return [
            'title' => $this->ukrainianTitle($anime) ?? $anime->title,
            'title_original' => $anime->title,
            'titles_uk_variants' => array_column($collected['titles_uk'] ?? [], 'text'),
            'year' => $anime->aired_from->year ?? $collected['year'] ?? null,
            'type' => $anime->type->getLabel(),
            'season' => ($collected['season_assumed'] ?? true) ? null : ($collected['season'] ?? null),
            'continuation' => $this->franchise->continuation($anime)->value,
            'previous_titles' => $this->franchise->previousTitles($anime),
            'previous_texts' => $this->previousTexts->for($description),
            'sources' => $sources,
            'glossary' => $this->glossary->for($description),
            'previous_text' => $description->text,
            'remark' => $description->remark,
        ];
    }

    private function ukrainianTitle(Anime $anime): ?string
    {
        $order = [AnimeTitleTypeEnum::Manual, AnimeTitleTypeEnum::Official, AnimeTitleTypeEnum::Main];

        return $anime->titles()
            ->where('language', 'uk')
            ->get()
            ->sortBy(static fn ($title): int => ($position = array_search($title->source, $order, true)) === false ? count($order) : $position)
            ->first()?->title;
    }
}
