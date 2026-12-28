<?php

namespace App\Services\CatalogQuality\Actions;

use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Jobs\FillMissingAnimeDataJob;
use App\Jobs\ImportAniDbTitlesJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Services\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Services\CatalogQuality\Queries\CatalogIssuesQuery;

final class ResolveCatalogIssueAction
{
    public function __construct(
        private readonly CatalogIssuesQuery $issues,
        private readonly DispatchAnimeImportAction $dispatch,
    ) {}

    /** @param array<int, int|string> $ids */
    public function handle(CatalogIssueEnum $issue, array $ids): int
    {
        if ($issue === CatalogIssueEnum::FailedSync || $ids === []) {
            return 0;
        }

        $records = $this->issues->forIssue($issue)
            ->whereKey($ids)
            ->get()
            ->filter(fn (Anime $anime): bool => $this->issues->blockedReason($issue, $anime) === null);

        if ($issue === CatalogIssueEnum::Placeholder) {
            return $records->filter(fn (Anime $anime): bool => $this->dispatch->handle($anime->mal_id))->count();
        }

        foreach ($records as $record) {
            $job = match ($issue) {
                CatalogIssueEnum::UkrainianTitle => new ImportAniDbTitlesJob($record->id),
                CatalogIssueEnum::Translation => new TranslateAnimeJob($record->id, withEpisodes: false),
                default => new FillMissingAnimeDataJob($record->id, $issue),
            };
            $job->dispatchTracked($record->mal_id, $record->id);
        }

        return $records->count();
    }
}
