<?php

namespace App\Domain\Catalog\ExternalIds;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Models\Anime;

class ExternalIdWriter
{
    /**
     * Add an ID. A known one only gets a better source.
     *
     * @return bool Whether the ID is new for this anime
     */
    public function add(Anime $anime, AnimeExternalSiteEnum $site, string $id, ExternalIdSourceEnum $source): bool
    {
        $record = $anime->externalIds()->firstOrCreate(['site' => $site, 'external_id' => $id], ['source' => $source]);

        if (! $record->wasRecentlyCreated && $source->value < $record->source->value) {
            $record->update(['source' => $source]);
        }

        return $record->wasRecentlyCreated;
    }

    /**
     * Save the IDs of a MAL answer. IDs from other sources and of sites missing in the answer stay.
     *
     * @param list<array{site: AnimeExternalSiteEnum, id: string}> $ids
     */
    public function replaceFromMal(Anime $anime, array $ids): void
    {
        foreach (collect($ids)->groupBy(static fn (array $entry): int => $entry['site']->value) as $site => $entries) {
            $anime->externalIds()
                ->where('site', $site)
                ->where('source', ExternalIdSourceEnum::Mal)
                ->whereNotIn('external_id', $entries->pluck('id'))
                ->delete();
        }

        foreach ($ids as $entry) {
            $this->add($anime, $entry['site'], $entry['id'], ExternalIdSourceEnum::Mal);
        }
    }
}
