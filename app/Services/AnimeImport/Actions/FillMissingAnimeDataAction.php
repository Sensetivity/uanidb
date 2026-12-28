<?php

namespace App\Services\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Services\AnimeImport\PartialAnimeData;
use App\Services\AnimeImport\Processors\CharacterProcessor;
use App\Services\AnimeImport\Processors\EpisodeProcessor;
use App\Services\AnimeImport\Processors\TaxonomyProcessor;
use Illuminate\Support\Facades\DB;

class FillMissingAnimeDataAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly CharacterProcessor $characterProcessor,
        private readonly EpisodeProcessor $episodeProcessor,
        private readonly TaxonomyProcessor $taxonomyProcessor,
    ) {}

    public function handle(Anime $anime, CatalogIssueEnum $issue): bool
    {
        $missing = Anime::query()->whereKey($anime->id)->withCatalogIssue($issue);
        if (! $missing->exists()) {
            return true;
        }

        $dto = match ($issue) {
            CatalogIssueEnum::Episodes => PartialAnimeData::forExisting($anime, episodes: $this->apiClient->getAnimeEpisodes($anime->mal_id)),
            CatalogIssueEnum::Characters => PartialAnimeData::forExisting($anime, characters: $this->apiClient->getAnimeCharacters($anime->mal_id)),
            CatalogIssueEnum::Genres, CatalogIssueEnum::Poster, CatalogIssueEnum::Synopsis => $this->apiClient->getAnime($anime->mal_id),
            default => throw new \InvalidArgumentException('Unsupported catalog issue'),
        };

        return DB::transaction(function () use ($missing, $dto, $issue): bool {
            $record = (clone $missing)->lockForUpdate()->first();
            if (! $record) {
                return true;
            }

            if ($dto instanceof AnimeFullDto) {
                if ($dto->episodes) {
                    $this->episodeProcessor->sync($record, $dto);
                } elseif ($dto->characters) {
                    $this->characterProcessor->sync($record, $dto);
                } else {
                    return false;
                }

                return true;
            }

            if (! $dto) {
                return false;
            }

            if ($issue === CatalogIssueEnum::Genres && $dto->genres) {
                $this->taxonomyProcessor->sync($record, new AnimeFullDto($dto));

                return $record->genres()->exists();
            }

            return match ($issue) {
                CatalogIssueEnum::Poster => filled($dto->imageUrl) && $record->update(['source_image_url' => $dto->imageUrl]),
                CatalogIssueEnum::Synopsis => filled($dto->synopsis) && $record->update(['synopsis' => $dto->synopsis]),
                default => false,
            };
        });
    }
}
