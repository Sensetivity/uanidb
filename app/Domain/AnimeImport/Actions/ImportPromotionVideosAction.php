<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\PartialAnimeData;
use App\Domain\AnimeImport\Processors\PromotionVideoProcessor;
use App\Models\Anime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportPromotionVideosAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly PromotionVideoProcessor $promotionVideoProcessor,
    ) {}

    public function handle(Anime $anime): void
    {
        try {
            $promotionVideos = $this->apiClient->getAnimeVideos($anime->mal_id);

            $fullDto = PartialAnimeData::forExisting($anime, promotionVideos: $promotionVideos);

            DB::transaction(function () use ($anime, $fullDto): void {
                $this->promotionVideoProcessor->sync($anime, $fullDto);
            });

            Log::info("Imported promotion videos for anime: {$anime->title} (ID: {$anime->id})");
        } catch (Throwable $e) {
            throw AnimeImportServiceException::wrap("Failed to import videos for anime {$anime->mal_id}", $e);
        }
    }
}
