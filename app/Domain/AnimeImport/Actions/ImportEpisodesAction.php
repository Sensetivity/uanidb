<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\PartialAnimeData;
use App\Domain\AnimeImport\Processors\EpisodeProcessor;
use App\Models\Anime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportEpisodesAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly EpisodeProcessor $episodeProcessor,
    ) {}

    public function handle(Anime $anime): void
    {
        if (! $anime->type->supportsEpisodes()) {
            return;
        }

        try {
            $episodes = $this->apiClient->getAnimeEpisodes($anime->mal_id);

            $fullDto = PartialAnimeData::forExisting($anime, episodes: $episodes);

            DB::transaction(function () use ($anime, $fullDto): void {
                $this->episodeProcessor->sync($anime, $fullDto);
            });

            Log::info("Imported episodes for anime: {$anime->title} (ID: {$anime->id})");
        } catch (Throwable $e) {
            throw AnimeImportServiceException::wrap("Failed to import episodes for anime {$anime->mal_id}", $e);
        }
    }
}
