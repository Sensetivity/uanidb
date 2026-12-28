<?php

namespace App\Services\CatalogQuality\Queries;

use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Services\AnimeImport\Queries\ActiveImports;
use Illuminate\Support\Facades\DB;

final class CatalogIssuesQuery
{
    /**
     * Why a card selected by forIssue() cannot be queued.
     */
    public function blockedReason(CatalogIssueEnum $issue, Anime $anime): ?string
    {
        return match (true) {
            $anime->getAttribute('active_import') !== null => 'У черзі або в роботі',
            $anime->mal_id < 1 => 'Немає MAL ID',
            $issue === CatalogIssueEnum::UkrainianTitle && ! $anime->anidb_id => 'Немає AniDB ID',
            default => null,
        };
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $counts = DB::query();

        foreach (CatalogIssueEnum::cases() as $issue) {
            $counts->selectSub(Anime::query()->withCatalogIssue($issue)->selectRaw('count(*)'), $issue->value);
        }

        return array_map('intval', (array) $counts->first());
    }

    public function forIssue(CatalogIssueEnum $issue): AnimeBuilder
    {
        return Anime::query()->withCatalogIssue($issue)
            ->addSelect(['active_import' => ActiveImports::query()->select('id')->limit(1)]);
    }
}
