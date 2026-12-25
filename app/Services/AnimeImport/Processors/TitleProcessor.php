<?php

namespace App\Services\AnimeImport\Processors;

use App\Dto\AnimeFullDto;
use App\Enums\AnimeTitleTypeEnum;
use App\Models\Anime;
use App\Models\AnimeTitle;

class TitleProcessor implements RelationProcessor
{
    public function clear(Anime $anime): void
    {
        // Titles from AniDB and manual ones do not come from MAL, so they stay.
        $anime->titles()->where('source', AnimeTitleTypeEnum::Jikan)->delete();
    }

    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        if (empty($dto->anime->titles)) {
            return;
        }

        $titles = [];

        foreach ($dto->anime->titles as $titleData) {
            $key = mb_strtolower(trim($titleData->title));
            $titles[$key] ??= [
                'anime_id'   => $anime->id,
                'title'      => $titleData->title,
                'language'   => $titleData->language->toIsoCode(),
                'source'     => AnimeTitleTypeEnum::Jikan->value,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // A kept title can have the same text.
        AnimeTitle::query()->insertOrIgnore(array_values($titles));
    }
}
