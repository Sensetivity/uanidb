<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Models\Anime;
use App\Models\PromotionVideo;

class PromotionVideoProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        if ($dto->promotionVideos === []) {
            return;
        }

        $anime->promotionVideos()->whereNotIn('video_url', array_column($dto->promotionVideos, 'videoUrl'))->delete();

        foreach ($dto->promotionVideos as $videoDto) {
            PromotionVideo::query()->updateOrCreate(
                [
                    'anime_id' => $anime->id,
                    'video_url' => $videoDto->videoUrl,
                ],
                [
                    'title' => $videoDto->title,
                ],
            );
        }
    }
}
