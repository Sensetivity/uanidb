<?php

namespace App\Domain\Sync\Queries;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Queries\ActiveImports;
use App\Domain\Sync\SyncPlanner;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class GetNextSyncBatch
{
    public function __construct(private readonly SyncPlanner $planner) {}

    /**
     * Anime that MAL has never filled are left to import:complete: there are thousands of them,
     * and that command has its own order and rejects hentai.
     *
     * @return Collection<int, Anime>
     */
    public function handle(int $limit = 10): Collection
    {
        if ($limit <= 0) {
            return new Collection();
        }

        $before = now()->subMinutes((int) config('services.anime_import.sync.min_resync_minutes', 10));
        $candidates = Anime::query()
            ->needingSync()
            ->orderBy('id')
            ->where('last_synced_at', '<=', $before)
            ->whereNotExists(ActiveImports::query()->select('id')->toBase())
            ->withCount(['episodes', 'characters'])
            ->withExists(['media as has_main_poster' => fn (Builder $media) => $media->where('collection_name', 'main_poster')])
            ->addSelect([
                'recent_episodes' => $this->recentAttempt(ImportJobTypeEnum::ImportEpisodes),
                'recent_characters' => $this->recentAttempt(ImportJobTypeEnum::ImportCharactersStaff),
                'recent_images' => $this->recentAttempt(ImportJobTypeEnum::DownloadImages),
            ]);

        // A card waiting for its next retry must not consume a batch slot.
        return new Collection($candidates->lazy(max(500, $limit))
            ->filter(fn (Anime $anime): bool => $this->planner->jobsFor($anime) !== [])
            ->take($limit)
            ->values()
            ->all());
    }

    /**
     * A failed request is repeated after a pause. An empty answer means that MAL has no such data,
     * so it is asked again only after the next base refresh.
     *
     * @return Builder<ImportLog>
     */
    private function recentAttempt(ImportJobTypeEnum $type): Builder
    {
        $minutes = (int) config('services.anime_import.sync.detail_retry_minutes', 60);

        return ImportLog::query()
            ->select('id')
            ->whereColumn('import_logs.anime_id', 'animes.id')
            ->where('job_type', $type)
            ->where(fn (Builder $attempt) => $attempt
                ->where(fn (Builder $failed) => $failed
                    ->where('status', ImportStatusEnum::Failed)
                    ->where('completed_at', '>', now()->subMinutes($minutes)))
                ->orWhere(fn (Builder $answered) => $answered
                    ->where('status', ImportStatusEnum::Completed)
                    ->whereColumn('import_logs.completed_at', '>=', 'animes.last_synced_at')))
            ->limit(1);
    }
}
