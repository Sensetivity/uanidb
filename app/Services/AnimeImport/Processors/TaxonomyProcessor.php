<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\MalEntryDto;
use App\Models\Anime;

class TaxonomyProcessor implements RelationProcessor
{
    /**
     * @param string $relation Relationship name on Anime model (e.g. 'genres', 'themes')
     * @param class-string $modelClass Model class to firstOrCreate (e.g. Genre::class)
     * @param string $dtoProperty Property name on AnimeDto (e.g. 'genres', 'themes')
     */
    public function __construct(
        private readonly string $relation,
        private readonly string $modelClass,
        private readonly string $dtoProperty,
    ) {}

    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        /** @var array<MalEntryDto> $terms */
        $terms = $dto->anime->{$this->dtoProperty};
        $ids = collect($terms)
            ->reject(static fn (MalEntryDto $term): bool => trim($term->name) === '')
            ->map(fn (MalEntryDto $term): int => $this->modelClass::query()->firstOrCreate(
                ['mal_title' => $term->name],
                ['name' => $term->name],
            )->id);

        if ($ids->isNotEmpty()) {
            $anime->{$this->relation}()->sync($ids->all());
        }
    }
}
