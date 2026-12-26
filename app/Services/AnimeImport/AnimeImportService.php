<?php

namespace App\Services\AnimeImport;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Dto\AnimeDto;
use App\Dto\AnimeFullDto;
use App\Enums\AnimeTypeEnum;
use App\Enums\CatalogIssueEnum;
use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\SeasonOfYearEnum;
use App\Models\Anime;
use App\Models\Genre;
use App\Models\ImportLog;
use App\Models\Season;
use App\Services\AnimeApi\JikanAnimeApiClientException;
use App\Services\AnimeImport\Processors\RelationProcessor;
use App\Services\Seasons\AnimeSeasonLinker;
use App\Services\Seasons\SeasonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnimeImportService
{
    /**
     * @param array<RelationProcessor> $processors
     * @param int $rateLimitDelay Delay in seconds between batch imports
     * @param array<RelationProcessor> $baseProcessors
     */
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly array             $processors,
        private readonly int               $rateLimitDelay = 2,
        private readonly array             $baseProcessors = [],
        private readonly AnimeSeasonLinker $seasonLinker = new AnimeSeasonLinker(),
    ) {}

    public function fillMissingData(Anime $anime, CatalogIssueEnum $issue): bool
    {
        $missing = Anime::query()->whereKey($anime->id)->withCatalogIssue($issue);
        if (! $missing->exists()) {
            return true;
        }

        $dto = match ($issue) {
            CatalogIssueEnum::Episodes => $this->buildPartialDto($anime, episodes: $this->apiClient->getAnimeEpisodes($anime->mal_id)),
            CatalogIssueEnum::Characters => $this->buildPartialDto($anime, characters: $this->apiClient->getAnimeCharacters($anime->mal_id)),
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
                    $this->findProcessor(Processors\EpisodeProcessor::class)->sync($record, $dto);
                } elseif ($dto->characters) {
                    $this->findProcessor(Processors\CharacterProcessor::class)->sync($record, $dto);
                } else {
                    return false;
                }

                return true;
            }

            if (! $dto) {
                return false;
            }

            if ($issue === CatalogIssueEnum::Genres && $dto->genres) {
                (new Processors\TaxonomyProcessor('genres', Genre::class, 'genres'))->sync($record, new AnimeFullDto($dto));

                return true;
            }

            return match ($issue) {
                CatalogIssueEnum::Poster => filled($dto->imageUrl) && $record->update(['source_image_url' => $dto->imageUrl]),
                CatalogIssueEnum::Synopsis => filled($dto->synopsis) && $record->update(['synopsis' => $dto->synopsis]),
                default => false,
            };
        });
    }

    /**
     * Import anime by MAL ID.
     *
     * @throws AnimeImportServiceException
     */
    public function importAnimeByMalId(int $malId, bool $forceUpdate = false, ?Season $season = null): ?Anime
    {
        $log = ImportLog::query()->create([
            'job_type' => ImportJobTypeEnum::ImportAnime,
            'mal_id' => $malId,
            'status' => ImportStatusEnum::Running,
            'started_at' => now(),
        ]);

        try {
            $premiereIsNew = $season && ! Anime::query()->withTrashed()->where('mal_id', $malId)->whereHas('premiereSeasons')->exists();
            $anime = $this->performFullImport($malId, $forceUpdate);
            if ($anime && $season) {
                $this->seasonLinker->attachListed($anime, $season, $premiereIsNew);
            }
        } catch (Throwable $error) {
            $log->markAsFailed($error->getMessage());

            throw $error;
        }

        if (!$anime) {
            $log->markAsFailed("MAL ID {$malId} not found");

            return null;
        }

        $log->anime_id = $anime->id;
        $log->markAsCompleted();

        return $anime;
    }

    /**
     * Import multiple anime by MAL IDs.
     *
     * @param array<int> $malIds
     * @return array<Anime>
     */
    public function importAnimeByMalIds(array $malIds, bool $forceUpdate = false): array
    {
        return $this->batchImport(
            $malIds,
            fn (int $malId) => $this->importAnimeByMalId($malId, $forceUpdate),
        );
    }

    /**
     * Import only base anime data (no episodes, characters, staff, or videos).
     *
     * @throws AnimeImportServiceException
     */
    public function importBaseAnimeByMalId(int $malId, bool $forceUpdate = false): ?Anime
    {
        try {
            $existingAnime = Anime::query()->withTrashed()->where('mal_id', $malId)->first();
            if ($existingAnime && !$forceUpdate && !$existingAnime->trashed() && !$this->isRelatedPlaceholder($existingAnime)) {
                return $existingAnime;
            }

            $dto = $this->apiClient->getAnime($malId);
            if (!$dto) {
                return null;
            }

            $fullDto = new AnimeFullDto(anime: $dto);

            return DB::transaction(function () use ($fullDto, $existingAnime) {
                if ($existingAnime) {
                    $this->updateAttributes($existingAnime, $fullDto);

                    $this->clearProcessors($existingAnime, $this->baseProcessors, $fullDto);
                    $this->syncBaseProcessors($existingAnime, $fullDto);

                    Log::info("Updated base anime: {$existingAnime->title} (ID: {$existingAnime->id})");

                    return $existingAnime;
                }

                $anime = Anime::query()->create($fullDto->anime->toModelAttributes());

                $this->syncBaseProcessors($anime, $fullDto);

                Log::info("Created base anime: {$anime->title} (ID: {$anime->id})");

                return $anime;
            });
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException('Failed to import base anime due to API error', $e);
        } catch (Throwable $e) {
            $this->handleException('Failed to import base anime', $e);
        }
    }

    /**
     * Import characters and staff for an existing anime.
     *
     * @throws AnimeImportServiceException
     */
    public function importCharactersAndStaff(Anime $anime): void
    {
        try {
            $characters = $this->apiClient->getAnimeCharacters($anime->mal_id);

            $staff = $this->apiClient->getAnimeStaff($anime->mal_id);

            $fullDto = $this->buildPartialDto($anime, characters: $characters, staff: $staff);

            DB::transaction(function () use ($anime, $fullDto) {
                $processors = [
                    $this->findProcessor(Processors\CharacterProcessor::class),
                    $this->findProcessor(Processors\StaffProcessor::class),
                ];

                $this->clearProcessors($anime, $processors, $fullDto);
                foreach ($processors as $processor) {
                    $processor->sync($anime, $fullDto);
                }
            });

            Log::info("Imported characters and staff for anime: {$anime->title} (ID: {$anime->id})");
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException("Failed to import characters/staff for anime {$anime->mal_id} due to API error", $e);
        } catch (Throwable $e) {
            $this->handleException("Failed to import characters/staff for anime {$anime->mal_id}", $e);
        }
    }

    /**
     * Import episodes for an existing anime.
     *
     * @throws AnimeImportServiceException
     */
    public function importEpisodes(Anime $anime): void
    {
        if (! $anime->type->supportsEpisodes()) {
            return;
        }

        try {
            $episodes = $this->apiClient->getAnimeEpisodes($anime->mal_id);

            $fullDto = $this->buildPartialDto($anime, episodes: $episodes);

            DB::transaction(function () use ($anime, $fullDto) {
                $this->findProcessor(Processors\EpisodeProcessor::class)->sync($anime, $fullDto);
            });

            Log::info("Imported episodes for anime: {$anime->title} (ID: {$anime->id})");
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException("Failed to import episodes for anime {$anime->mal_id} due to API error", $e);
        } catch (Throwable $e) {
            $this->handleException("Failed to import episodes for anime {$anime->mal_id}", $e);
        }
    }

    /**
     * Import promotion videos for an existing anime.
     *
     * @throws AnimeImportServiceException
     */
    public function importPromotionVideos(Anime $anime): void
    {
        try {
            $promotionVideos = $this->apiClient->getAnimeVideos($anime->mal_id);

            $fullDto = $this->buildPartialDto($anime, promotionVideos: $promotionVideos);

            DB::transaction(function () use ($anime, $fullDto) {
                $processor = $this->findProcessor(Processors\PromotionVideoProcessor::class);
                $this->clearProcessors($anime, [$processor], $fullDto);
                $processor->sync($anime, $fullDto);
            });

            Log::info("Imported promotion videos for anime: {$anime->title} (ID: {$anime->id})");
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException("Failed to import videos for anime {$anime->mal_id} due to API error", $e);
        } catch (Throwable $e) {
            $this->handleException("Failed to import videos for anime {$anime->mal_id}", $e);
        }
    }

    /**
     * Import one page at a time so the command can release completed pages.
     *
     * @return iterable<Anime>
     *
     * @throws AnimeImportServiceException
     */
    public function importSeasonalAnime(int $year, string $season, ?int $pages = null, bool $forceUpdate = false): iterable
    {
        $seasonEnum = SeasonOfYearEnum::fromString($season);
        if (! $seasonEnum || ($pages !== null && $pages < 1)) {
            throw new AnimeImportServiceException('Invalid season or page limit.');
        }

        $seen = [];
        $failed = [];
        $target = null;

        try {
            for ($page = 1; $pages === null || $page <= $pages; $page++) {
                $pageResults = $this->apiClient->getSeasonalAnime($year, $season, $page);
                if (empty($pageResults)) {
                    break;
                }

                $target ??= $this->seasonLinker->resolve(new SeasonPeriod($year, $seasonEnum));
                $before = count($seen);
                foreach ($pageResults as $item) {
                    if (isset($seen[$item->malId])) {
                        continue;
                    }

                    $seen[$item->malId] = true;
                    try {
                        $anime = $this->importAnimeByMalId($item->malId, $forceUpdate, $target);
                    } catch (AnimeImportServiceException) {
                        $anime = null;
                    }

                    if ($anime) {
                        yield $anime;
                    } else {
                        $failed[] = $item->malId;
                    }

                    if ($anime?->wasRecentlyCreated || $forceUpdate || ! $anime) {
                        sleep($this->rateLimitDelay);
                    }
                }

                if (count($seen) === $before) {
                    throw new AnimeImportServiceException("Season page {$page} repeated previously returned entries.");
                }
            }
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException('Failed to import seasonal anime due to API error', $e);
        } catch (Throwable $e) {
            $this->handleException('Failed to import seasonal anime', $e);
        }

        if ($failed) {
            throw new AnimeImportServiceException('Failed MAL IDs: ' . implode(', ', $failed));
        }
    }

    /**
     * Import top anime.
     *
     * @return array<Anime>
     *
     * @throws AnimeImportServiceException
     */
    public function importTopAnime(string $type = 'all', int $pages = 1, bool $forceUpdate = false): array
    {
        try {
            $animeList = [];

            for ($page = 1; $page <= $pages; $page++) {
                $pageResults = $this->apiClient->getTopAnime($type, $page);
                if (empty($pageResults)) {
                    break;
                }

                $animeList = array_merge($animeList, $pageResults);

                if ($page < $pages) {
                    sleep($this->rateLimitDelay);
                }
            }

            return $this->importAnimeList($animeList, $forceUpdate);
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException('Failed to import top anime due to API error', $e);
        } catch (Throwable $e) {
            $this->handleException('Failed to import top anime', $e);
        }
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<Anime>
     */
    private function batchImport(array $items, callable $importCallback): array
    {
        $results = [];

        foreach ($items as $item) {
            try {
                $result = $importCallback($item);
                if ($result) {
                    $results[] = $result;
                }
            } catch (Throwable $e) {
                Log::warning('Import failed for item: ' . json_encode($item), [
                    'exception' => $e->getMessage(),
                ]);

                continue;
            }

            sleep($this->rateLimitDelay);
        }

        return $results;
    }

    private function buildFullDto(AnimeDto $dto): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: $dto,
            episodes: $dto->type->supportsEpisodes() ? $this->apiClient->getAnimeEpisodes($dto->malId) : [],
            characters: $this->apiClient->getAnimeCharacters($dto->malId),
            staff: $this->apiClient->getAnimeStaff($dto->malId),
            promotionVideos: $this->apiClient->getAnimeVideos($dto->malId),
        );
    }

    /**
     * @param  array<int, mixed>  $episodes
     * @param  array<int, mixed>  $characters
     * @param  array<int, mixed>  $staff
     * @param  array<int, mixed>  $promotionVideos
     */
    private function buildPartialDto(
        Anime $anime,
        array $episodes = [],
        array $characters = [],
        array $staff = [],
        array $promotionVideos = [],
    ): AnimeFullDto {
        $animeDto = new AnimeDto(
            malId: $anime->mal_id,
            title: $anime->title,
            type: $anime->type,
        );

        return new AnimeFullDto(
            anime: $animeDto,
            episodes: $episodes,
            characters: $characters,
            staff: $staff,
            promotionVideos: $promotionVideos,
        );
    }

    /** @param array<RelationProcessor> $processors */
    private function clearProcessors(Anime $anime, array $processors, AnimeFullDto $fullDto): void
    {
        foreach ($processors as $processor) {
            // MAL detail pages report only the premiere, not every season of broadcast.
            if ($processor instanceof Processors\SeasonProcessor) {
                continue;
            }

            // Episodes are updated in place to keep translations and manual edits.
            if ($processor instanceof Processors\EpisodeProcessor) {
                continue;
            }

            // MAL sometimes answers with an empty list, so keep what is already stored.
            $isEmpty = match (true) {
                $processor instanceof Processors\CharacterProcessor => $fullDto->characters === [],
                $processor instanceof Processors\StaffProcessor => $fullDto->staff === [],
                $processor instanceof Processors\PromotionVideoProcessor => $fullDto->promotionVideos === [],
                default => false,
            };

            if (! $isEmpty) {
                $processor->clear($anime);
            }
        }
    }

    private function createAnime(AnimeFullDto $fullDto): Anime
    {
        $anime = Anime::query()->create($fullDto->anime->toModelAttributes());

        $this->syncProcessors($anime, $fullDto);

        Log::info("Created anime: {$anime->title} (ID: {$anime->id})");

        return $anime;
    }

    private function findProcessor(string $class): RelationProcessor
    {
        foreach ($this->processors as $processor) {
            if ($processor instanceof $class) {
                return $processor;
            }
        }

        throw new \RuntimeException("Processor {$class} not found.");
    }

    /**
     * @throws AnimeImportServiceException
     */
    private function handleException(string $message, Throwable $e): never
    {
        Log::error($message, [
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);

        throw new AnimeImportServiceException("{$message}: {$e->getMessage()}", 0, $e);
    }

    /**
     * @param array<AnimeDto> $animeList
     * @return array<Anime>
     */
    private function importAnimeList(array $animeList, bool $forceUpdate = false): array
    {
        return $this->batchImport(
            $animeList,
            fn (AnimeDto $dto) => $this->importAnimeByMalId($dto->malId, $forceUpdate),
        );
    }

    private function isRelatedPlaceholder(Anime $anime): bool
    {
        return $anime->type === AnimeTypeEnum::UNKNOWN
            && Anime::query()->whereKey($anime->id)->relatedPlaceholders()->exists();
    }

    private function performFullImport(int $malId, bool $forceUpdate): ?Anime
    {
        try {
            $existingAnime = Anime::query()->withTrashed()->where('mal_id', $malId)->first();
            if ($existingAnime && !$forceUpdate && !$existingAnime->trashed() && !$this->isRelatedPlaceholder($existingAnime)) {
                return $existingAnime;
            }

            $dto = $this->apiClient->getAnime($malId);
            if (!$dto) {
                return null;
            }

            $fullDto = $this->buildFullDto($dto);

            return DB::transaction(function () use ($fullDto, $existingAnime) {
                if ($existingAnime) {
                    return $this->updateAnime($existingAnime, $fullDto);
                }

                return $this->createAnime($fullDto);
            });
        } catch (JikanAnimeApiClientException $e) {
            $this->handleException('Failed to import anime due to API error', $e);
        } catch (Throwable $e) {
            $this->handleException('Failed to import anime', $e);
        }
    }

    private function syncBaseProcessors(Anime $anime, AnimeFullDto $fullDto): void
    {
        foreach ($this->baseProcessors as $processor) {
            $processor->sync($anime, $fullDto);
        }
    }

    private function syncProcessors(Anime $anime, AnimeFullDto $fullDto): void
    {
        foreach ($this->processors as $processor) {
            $processor->sync($anime, $fullDto);
        }
    }

    private function updateAnime(Anime $anime, AnimeFullDto $fullDto): Anime
    {
        $this->updateAttributes($anime, $fullDto);

        $this->clearProcessors($anime, $this->processors, $fullDto);
        $this->syncProcessors($anime, $fullDto);

        Log::info("Updated anime: {$anime->title} (ID: {$anime->id})");

        return $anime;
    }

    /**
     * Update the base fields. Importing a deleted anime brings it back.
     */
    private function updateAttributes(Anime $anime, AnimeFullDto $fullDto): void
    {
        if ($anime->trashed()) {
            $anime->restore();
        }

        $anime->update($fullDto->anime->toModelAttributes());
    }
}
