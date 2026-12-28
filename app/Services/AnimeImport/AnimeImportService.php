<?php

namespace App\Services\AnimeImport;

use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\Season;
use App\Services\AnimeImport\Actions\FillMissingAnimeDataAction;
use App\Services\AnimeImport\Actions\ImportAnimeAction;
use App\Services\AnimeImport\Actions\ImportAnimeBatchAction;
use App\Services\AnimeImport\Actions\ImportBaseAnimeAction;
use App\Services\AnimeImport\Actions\ImportCharactersAndStaffAction;
use App\Services\AnimeImport\Actions\ImportEpisodesAction;
use App\Services\AnimeImport\Actions\ImportPromotionVideosAction;
use App\Services\AnimeImport\Actions\ImportSeasonalAnimeAction;
use App\Services\AnimeImport\Actions\ImportTopAnimeAction;

class AnimeImportService
{
    public function __construct(
        private readonly FillMissingAnimeDataAction $fillMissingData,
        private readonly ImportAnimeAction $importAnimeByMalId,
        private readonly ImportAnimeBatchAction $importAnimeByMalIds,
        private readonly ImportBaseAnimeAction $importBaseAnimeByMalId,
        private readonly ImportCharactersAndStaffAction $importCharactersAndStaff,
        private readonly ImportEpisodesAction $importEpisodes,
        private readonly ImportPromotionVideosAction $importPromotionVideos,
        private readonly ImportSeasonalAnimeAction $importSeasonalAnime,
        private readonly ImportTopAnimeAction $importTopAnime,
    ) {}

    public function fillMissingData(Anime $anime, CatalogIssueEnum $issue): bool
    {
        return $this->fillMissingData->handle($anime, $issue);
    }

    public function importAnimeByMalId(int $malId, bool $forceUpdate = false, ?Season $season = null): ?Anime
    {
        return $this->importAnimeByMalId->handle($malId, $forceUpdate, $season);
    }

    /**
     * @param array<int> $malIds
     * @return list<Anime>
     */
    public function importAnimeByMalIds(array $malIds, bool $forceUpdate = false): array
    {
        return $this->importAnimeByMalIds->handle($malIds, $forceUpdate);
    }

    public function importBaseAnimeByMalId(int $malId, bool $forceUpdate = false): ?Anime
    {
        return $this->importBaseAnimeByMalId->handle($malId, $forceUpdate);
    }

    public function importCharactersAndStaff(Anime $anime): void
    {
        $this->importCharactersAndStaff->handle($anime);
    }

    public function importEpisodes(Anime $anime): void
    {
        $this->importEpisodes->handle($anime);
    }

    public function importPromotionVideos(Anime $anime): void
    {
        $this->importPromotionVideos->handle($anime);
    }

    /** @return iterable<Anime> */
    public function importSeasonalAnime(int $year, string $season, ?int $pages = null, bool $forceUpdate = false): iterable
    {
        return $this->importSeasonalAnime->handle($year, $season, $pages, $forceUpdate);
    }

    /** @return list<Anime> */
    public function importTopAnime(string $type = 'all', int $pages = 1, bool $forceUpdate = false): array
    {
        return $this->importTopAnime->handle($type, $pages, $forceUpdate);
    }
}
