<?php

namespace App\Services\AnimeImport;

use App\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\Season;
use App\Services\AnimeImport\Actions\FillMissingAnimeData;
use App\Services\AnimeImport\Actions\ImportAnime;
use App\Services\AnimeImport\Actions\ImportAnimeBatch;
use App\Services\AnimeImport\Actions\ImportBaseAnime;
use App\Services\AnimeImport\Actions\ImportCharactersAndStaff;
use App\Services\AnimeImport\Actions\ImportEpisodes;
use App\Services\AnimeImport\Actions\ImportPromotionVideos;
use App\Services\AnimeImport\Actions\ImportSeasonalAnime;
use App\Services\AnimeImport\Actions\ImportTopAnime;

class AnimeImportService
{
    public function __construct(
        private readonly FillMissingAnimeData $fillMissingData,
        private readonly ImportAnime $importAnimeByMalId,
        private readonly ImportAnimeBatch $importAnimeByMalIds,
        private readonly ImportBaseAnime $importBaseAnimeByMalId,
        private readonly ImportCharactersAndStaff $importCharactersAndStaff,
        private readonly ImportEpisodes $importEpisodes,
        private readonly ImportPromotionVideos $importPromotionVideos,
        private readonly ImportSeasonalAnime $importSeasonalAnime,
        private readonly ImportTopAnime $importTopAnime,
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
