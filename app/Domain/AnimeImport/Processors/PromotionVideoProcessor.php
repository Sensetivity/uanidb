<?php

namespace App\Domain\AnimeImport\Processors;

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

        $anime->promotionVideos()->where('is_manual', false)->whereNotIn('video_url', array_column($dto->promotionVideos, 'videoUrl'))->delete();
        $manualUrls = $anime->promotionVideos()->where('is_manual', true)->pluck('video_url')->all();

        foreach ($dto->promotionVideos as $videoDto) {
            if (in_array($videoDto->videoUrl, $manualUrls, true)) {
                continue;
            }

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
