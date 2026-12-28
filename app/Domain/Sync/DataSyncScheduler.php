<?php

namespace App\Domain\Sync;

use App\Domain\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Domain\AnimeImport\Jobs\DownloadAnimeImagesJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Jobs\ImportCharactersStaffJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\Sync\Actions\RecalculateSyncPrioritiesAction;
use App\Domain\Sync\Queries\GetNextSyncBatch;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Collection;

class DataSyncScheduler
{
    public function __construct(
        private readonly RecalculateSyncPrioritiesAction $priorities,
        private readonly GetNextSyncBatch $batch,
        private readonly SyncPlanner $planner,
        private readonly DispatchAnimeImportAction $dispatchImport,
    ) {}

    /**
     * Determine which jobs to dispatch for the given anime.
     *
     * @return array<class-string>
     */
    public function determineSyncJobs(Anime $anime): array
    {
        if (!array_key_exists('has_main_poster', $anime->getAttributes())) {
            $anime->loadExists(['media as has_main_poster' => fn ($media) => $media->where('collection_name', 'main_poster')]);
        }

        return $this->planner->jobsFor($anime);
    }

    /**
     * Dispatch the appropriate sync jobs for an anime.
     */
    public function dispatchSyncForAnime(Anime $anime): bool
    {
        $jobs = $this->determineSyncJobs($anime);

        if ($jobs === [ImportAnimeJob::class]) {
            return $this->dispatchImport->handle($anime->mal_id, forceUpdate: true);
        }

        foreach ($jobs as $jobClass) {
            match ($jobClass) { // @phpstan-ignore match.unhandled
                ImportEpisodesJob::class => ImportEpisodesJob::dispatch($anime->id),
                ImportCharactersStaffJob::class => ImportCharactersStaffJob::dispatch($anime->id),
                DownloadAnimeImagesJob::class => DownloadAnimeImagesJob::dispatch($anime->id),
            };
        }

        return $jobs !== [];
    }

    /**
     * Get the next batch of anime to sync, excluding currently-running and recently-synced.
     *
     * @return Collection<int, Anime>
     */
    public function getNextBatch(int $limit = 10): Collection
    {
        return $this->batch->handle($limit);
    }

    /**
     * Recalculate sync priorities for all anime.
     */
    public function recalculateAllPriorities(bool $persist = true): int
    {
        return $this->priorities->handle($persist);
    }
}
