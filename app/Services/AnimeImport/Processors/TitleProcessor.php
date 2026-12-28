<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\AnimeTitleDto;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Models\Anime;
use App\Models\AnimeTitle;

class TitleProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $titles = collect($dto->anime->titles)
            ->reject(static fn (AnimeTitleDto $title): bool => trim($title->title) === '')
            ->uniqueStrict(static fn (AnimeTitleDto $title): string => mb_strtolower(trim($title->title)))
            ->map(static fn (AnimeTitleDto $title): array => [
                'anime_id' => $anime->id,
                'title' => $title->title,
                'language' => $title->language->toIsoCode(),
                'source' => AnimeTitleTypeEnum::Jikan->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if ($titles->isEmpty()) {
            return;
        }

        $anime->titles()->where('source', AnimeTitleTypeEnum::Jikan)->delete();

        // A kept title can have the same text.
        AnimeTitle::query()->insertOrIgnore($titles->values()->all());
    }
}
