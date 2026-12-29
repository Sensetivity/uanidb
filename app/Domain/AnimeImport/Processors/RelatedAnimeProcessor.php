<?php

namespace App\Domain\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeEntryDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeGroupDto;
use App\Domain\AnimeImport\Enums\MalEntryTypeEnum;
use App\Domain\Catalog\AnimeRelations;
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
                    && $entry->malId > 0 && $entry->malId !== (int) $anime->mal_id && trim($entry->name) !== '')
                ->map(fn (RelatedAnimeEntryDto $entry): array => [
                    'id' => $this->findOrCreatePlaceholder($entry)->id,
                    'relation_type' => $group->relation,
                ]),
        );

        if ($relationTypes->isNotEmpty()) {
            $protected = AnimeRelations::overrides($anime)->lockForUpdate()->pluck('related_anime_id');
            $anime->relatedAnime()->wherePivotNotIn('related_anime_id', $protected)->sync($relationTypes
                ->mapWithKeys(static fn (array $related): array => [$related['id'] => ['relation_type' => $related['relation_type']]])
                ->except($protected)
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
