<?php

namespace App\Services\CatalogQuality\Actions;

use App\Enums\CatalogIssueEnum;
use App\Jobs\FillMissingAnimeDataJob;
use App\Jobs\ImportAniDbTitlesJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Services\AnimeImport\Actions\DispatchAnimeImport;
use App\Services\CatalogQuality\Queries\CatalogIssuesQuery;

final class ResolveCatalogIssue
{
    public function __construct(
        private readonly CatalogIssuesQuery $issues,
        private readonly DispatchAnimeImport $dispatch,
    ) {}

    /** @param array<int, int|string> $ids */
    public function handle(CatalogIssueEnum $issue, array $ids): int
    {
        if ($issue === CatalogIssueEnum::FailedSync || $ids === []) {
            return 0;
        }

        $records = $this->issues->forIssue($issue)
            ->whereKey($ids)
            ->where('mal_id', '>', 0)
            ->when($issue === CatalogIssueEnum::UkrainianTitle, fn ($query) => $query->where('anidb_id', '>', 0))
            ->get()
            ->whereNull('active_import');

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
