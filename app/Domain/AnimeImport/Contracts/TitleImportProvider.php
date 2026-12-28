<?php

namespace App\Domain\AnimeImport\Contracts;

use App\Domain\AnimeImport\Dto\AnimeTitleImportDto;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Models\Anime;
use App\Models\Episode;

interface TitleImportProvider
{
    /**
     * Get Ukrainian titles for an anime from this provider.
     *
     * @return AnimeTitleImportDto[]
     */
    public function getAnimeUkTitles(Anime $anime): array;

    /**
     * Get Ukrainian title for a specific episode from this provider.
     */
    public function getEpisodeUkTitle(Episode $episode): ?EpisodeTitleImportDto;
}
