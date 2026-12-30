<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\UkrainianTitle;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Domain\Catalog\ExternalIds\ExternalIdWriter;
use App\Models\Anime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Adds Ukrainian titles and AniDB IDs from the list collected beforehand. Known titles stay as they are.
 */
class ImportCatalogUkrainianTitlesAction
{
    public function __construct(private readonly ExternalIdWriter $externalIds) {}

    /**
     * @param string $path JSON list of {mal_id, anidb_id, titles}
     * @param array<int, true> $hentai MAL IDs to leave as they are
     * @return int Number of new titles
     */
    public function handle(string $path, bool $dryRun = false, array $hentai = []): int
    {
        $added = 0;

        foreach (File::json($path, JSON_THROW_ON_ERROR) as $entry) {
            $anime = isset($hentai[$entry['mal_id']]) ? null : Anime::query()->where('mal_id', $entry['mal_id'])->first();
            if (! $anime) {
                continue;
            }

            $titles = array_filter(
                array_unique(array_map(UkrainianTitle::normalize(...), $entry['titles'])),
                static fn (string $title): bool => ! $anime->titles()->where('title', $title)->exists(),
            );
            $added += count($titles);

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($anime, $entry, $titles): void {
                foreach ($titles as $title) {
                    $anime->titles()->firstOrCreate(['title' => $title], ['language' => 'uk', 'source' => AnimeTitleTypeEnum::Syn]);
                }

                if ($entry['anidb_id']) {
                    $this->externalIds->add($anime, AnimeExternalSiteEnum::AniDb, (string) $entry['anidb_id'], ExternalIdSourceEnum::File);
                }
            });
        }

        return $added;
    }
}
