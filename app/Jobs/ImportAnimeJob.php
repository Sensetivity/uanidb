<?php

namespace App\Jobs;

use App\Enums\ImportJobTypeEnum;
use App\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Services\AnimeImport\AnimeImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

class ImportAnimeJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $backoff = 30;
    public int $timeout = 120;
    public int $tries = 3;

    public function __construct(
        private readonly int $malId,
        private readonly bool $forceUpdate = false,
        private readonly bool $translate = false,
    ) {}

    public function handle(AnimeImportService $importService): void
    {
        $existing = Anime::query()->where('mal_id', $this->malId)->first();

        $this->runWithImportLog($existing, function ($importLog) use ($importService, $existing): void {
            Log::info("ImportAnimeJob: Starting import for MAL ID {$this->malId}.");

            $anime = $importService->importBaseAnimeByMalId($this->malId, $this->forceUpdate);

            if (! $anime) {
                Log::warning("ImportAnimeJob: Anime MAL ID {$this->malId} not found on API.");
                $importLog->markAsFailed("Аніме з MAL ID {$this->malId} не знайдено на MyAnimeList.");
                $existing?->markSyncFailed();

                return;
            }

            $importLog->update(['anime_id' => $anime->id]);

            $jobs = [
                new ImportCharactersStaffJob($anime->id),
                new ImportVideosJob($anime->id),
                new DownloadAnimeImagesJob($anime->id),
            ];

            if ($anime->type->supportsEpisodes()) {
                array_unshift($jobs, new ImportEpisodesJob($anime->id));
            }

            if ($this->translate) {
                $jobs[] = new TranslateAnimeJob($anime->id);
            }

            $jobNames = array_map(fn ($j) => class_basename($j), $jobs);
            Log::info("ImportAnimeJob: Dispatching chain [" . implode(' → ', $jobNames) . "] for '{$anime->title}'.");

            Bus::chain($jobs)->dispatch();

            // An existing anime is marked together with its log.
            if (! $existing) {
                $anime->markAsSynced();
            }

            Log::info("ImportAnimeJob: Completed base import for '{$anime->title}' (MAL ID: {$this->malId}), chain dispatched.");
        }, $this->malId);
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportAnime;
    }
}
