<?php

namespace App\Services\CatalogQuality\Queries;

use App\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Services\AnimeImport\Queries\ActiveImports;
use Illuminate\Support\Facades\DB;

final class CatalogIssuesQuery
{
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
