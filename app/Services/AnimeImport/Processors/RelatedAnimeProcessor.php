<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeEntryDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeGroupDto;
use App\Domain\AnimeImport\Enums\MalEntryTypeEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Illuminate\Support\Collection;

class RelatedAnimeProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $relationTypes = collect($dto->anime->relatedAnime)->flatMap(
            fn (RelatedAnimeGroupDto $group): Collection => collect($group->entries)
                ->filter(static fn (RelatedAnimeEntryDto $entry): bool => $entry->type === MalEntryTypeEnum::Anime
                    && $entry->malId > 0 && trim($entry->name) !== '')
                ->map(fn (RelatedAnimeEntryDto $entry): array => [
                    'id' => $this->findOrCreatePlaceholder($entry)->id,
                    'relation_type' => $group->relation,
                ]),
        );

        if ($relationTypes->isNotEmpty()) {
            $anime->relatedAnime()->sync($relationTypes
                ->mapWithKeys(static fn (array $related): array => [$related['id'] => ['relation_type' => $related['relation_type']]])
                ->all());
        }
    }

    private function findOrCreatePlaceholder(RelatedAnimeEntryDto $entry): Anime
    {
        return Anime::query()->withTrashed()->firstOrCreate(
            ['mal_id' => $entry->malId],
            [
                'title' => $entry->name,
                'type' => AnimeTypeEnum::UNKNOWN,
                'status' => AnimeStatusEnum::NOT_YET_AIRED,
                'aired_unknown' => false,
            ],
        );
    }
}
