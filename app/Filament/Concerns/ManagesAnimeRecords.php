<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;

/**
 * For tabs of an anime that change its data: the tab is read-only on the view page and for a deleted anime.
 */
trait ManagesAnimeRecords
{
    private function canManage(): bool
    {
        /** @var Anime $anime */
        $anime = $this->getOwnerRecord();

        return ! $this->isReadOnly() && ! $anime->trashed() && AnimeResource::canEdit($anime);
    }
}
