<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\AnimeWriter;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Events\AnimeImported;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\Processors\RelationProcessor;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Closure;
use Throwable;

class ImportBaseAnimeAction
{
    /**
     * @param list<RelationProcessor> $baseProcessors
     * @param list<RelationProcessor> $detailProcessors
     */
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly AnimeWriter $writer,
        private readonly array $baseProcessors,
        private readonly array $detailProcessors,
    ) {}

    /** @param (Closure(AnimeDto): AnimeFullDto)|null $loadDetails */
    public function handle(int $malId, bool $forceUpdate = false, ?Closure $loadDetails = null): ?Anime
    {
        try {
            $existing = Anime::query()->withTrashed()->where('mal_id', $malId)->first();
            if ($existing && !$forceUpdate && !$existing->trashed() && !$this->isRelatedPlaceholder($existing)) {
                return $existing;
            }

            $dto = $this->fetchBaseAnime($malId, $existing);
            if (!$dto) {
                return null;
            }

            $anime = $loadDetails
                ? $this->writer->save($loadDetails($dto), $existing, [...$this->baseProcessors, ...$this->detailProcessors])
                : $this->writer->save(new AnimeFullDto($dto), $existing, $this->baseProcessors);

            AnimeImported::dispatch($anime);

            return $anime;
        } catch (Throwable $error) {
            throw AnimeImportServiceException::wrap($loadDetails ? 'Failed to import anime' : 'Failed to import base anime', $error);
        }
    }

    private function fetchBaseAnime(int $malId, ?Anime $existing): ?AnimeDto
    {
        try {
            $dto = $this->apiClient->getAnime($malId);
        } catch (Throwable $error) {
            $existing?->markSyncFailed();

            throw $error;
        }

        if (!$dto) {
            $existing?->markSyncFailed();
        }

        return $dto;
    }

    private function isRelatedPlaceholder(Anime $anime): bool
    {
        return $anime->type === AnimeTypeEnum::UNKNOWN
            && Anime::query()->whereKey($anime->id)->relatedPlaceholders()->exists();
    }
}
