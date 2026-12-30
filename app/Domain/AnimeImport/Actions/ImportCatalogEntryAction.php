<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Dto\CatalogEntryDto;
use App\Domain\AnimeImport\Enums\CatalogEntryResultEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Domain\Catalog\ExternalIds\ExternalIdWriter;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Domain\Catalog\Seasons\SeasonPeriod;
use App\Models\Anime;
use App\Models\AnimeExternalId;
use Illuminate\Support\Facades\DB;

/**
 * Adds an anime of the offline catalog file or fills only what a known one lacks.
 * last_synced_at stays empty, so MAL can still fill the rest.
 */
class ImportCatalogEntryAction
{
    public function __construct(
        private readonly ExternalIdWriter $externalIds,
        private readonly AnimeSeasonLinker $seasons,
    ) {}

    public function handle(CatalogEntryDto $entry, bool $dryRun = false): CatalogEntryResultEnum
    {
        if (count($entry->malIds) !== 1) {
            return $entry->malIds === [] ? CatalogEntryResultEnum::NoMalId : CatalogEntryResultEnum::SeveralMalIds;
        }

        $anime = Anime::query()->withTrashed()->where('mal_id', $entry->malIds[0])->first();

        $skipped = match (true) {
            (bool) $anime?->trashed() => CatalogEntryResultEnum::Deleted,
            $entry->isHentai => $anime ? CatalogEntryResultEnum::HentaiInCatalog : CatalogEntryResultEnum::Hentai,
            ! $anime && ! $entry->status => CatalogEntryResultEnum::UnknownStatus,
            default => null,
        };
        if ($skipped) {
            return $skipped;
        }

        $anime ??= new Anime(['mal_id' => $entry->malIds[0], 'title' => $entry->title]);
        $this->fillMissing($anime, $entry);

        $newIds = $this->newIds($anime, $entry);
        $premiere = $this->missingPremiere($anime, $entry);
        $result = match (true) {
            ! $anime->exists => CatalogEntryResultEnum::Created,
            $anime->isDirty() || $newIds !== [] || $premiere !== null => CatalogEntryResultEnum::Updated,
            default => CatalogEntryResultEnum::Unchanged,
        };

        if (! $dryRun && $result !== CatalogEntryResultEnum::Unchanged) {
            DB::transaction(function () use ($anime, $newIds, $premiere): void {
                $anime->save();

                foreach ($newIds as $id) {
                    $this->externalIds->add($anime, $id['site'], $id['id'], ExternalIdSourceEnum::File);
                }

                if ($premiere) {
                    $this->seasons->syncPremiere($anime, $premiere);
                }
            });
        }

        return $result;
    }

    private function fillMissing(Anime $anime, CatalogEntryDto $entry): void
    {
        // A card created for a related anime has a type and a status only because the columns require them.
        if (! $anime->exists || ($anime->last_synced_at === null && $anime->type === AnimeTypeEnum::UNKNOWN)) {
            $anime->type = $entry->type;
            $anime->status = $entry->status ?? $anime->status;
        }

        $anime->episode_count ??= $entry->episodeCount;
        $anime->duration ??= $entry->duration;
        $anime->source_image_url = $anime->source_image_url ?: $entry->imageUrl;
    }

    /**
     * The season of the file when the anime has no premiere yet, not even in a deleted season.
     */
    private function missingPremiere(Anime $anime, CatalogEntryDto $entry): ?SeasonPeriod
    {
        if (! $entry->season || ! $entry->year || ($anime->exists && $anime->premiereSeasons()->withTrashed()->exists())) {
            return null;
        }

        return new SeasonPeriod($entry->year, $entry->season);
    }

    /** @return list<array{site: \App\Domain\Catalog\Enums\AnimeExternalSiteEnum, id: string}> */
    private function newIds(Anime $anime, CatalogEntryDto $entry): array
    {
        $known = $anime->exists ? $anime->externalIds()->get() : collect();

        return array_values(array_filter($entry->externalIds, static fn (array $id): bool => ! $known->contains(
            static fn (AnimeExternalId $record): bool => $record->site === $id['site'] && $record->external_id === $id['id'],
        )));
    }
}
