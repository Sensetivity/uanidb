<?php

namespace App\Services\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Models\Season;
use Throwable;

class ImportAnimeAction
{
    public function __construct(
        private readonly ImportBaseAnimeAction $base,
        private readonly AnimeDataProvider $apiClient,
        private readonly AnimeSeasonLinker $seasonLinker,
    ) {}

    public function handle(int $malId, bool $forceUpdate = false, ?Season $season = null): ?Anime
    {
        $log = ImportLog::query()->create([
            'job_type' => ImportJobTypeEnum::ImportAnime,
            'mal_id' => $malId,
            'status' => ImportStatusEnum::Running,
            'started_at' => now(),
        ]);

        try {
            $premiereIsNew = $season && ! Anime::query()->withTrashed()->where('mal_id', $malId)->whereHas('premiereSeasons')->exists();
            $anime = $this->base->handle($malId, $forceUpdate, $this->buildFullDto(...));
            if ($anime && $season) {
                $this->seasonLinker->attachListed($anime, $season, $premiereIsNew);
            }
        } catch (Throwable $error) {
            $log->markAsFailed($error->getMessage());

            throw $error;
        }

        if (!$anime) {
            $log->markAsFailed("MAL ID {$malId} not found");

            return null;
        }

        $log->anime_id = $anime->id;
        $log->markAsCompleted();

        return $anime;
    }

    private function buildFullDto(AnimeDto $dto): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: $dto,
            episodes: $dto->type->supportsEpisodes() ? $this->apiClient->getAnimeEpisodes($dto->malId) : [],
            characters: $this->apiClient->getAnimeCharacters($dto->malId),
            staff: $this->apiClient->getAnimeStaff($dto->malId),
            promotionVideos: $this->apiClient->getAnimeVideos($dto->malId),
        );
    }
}
