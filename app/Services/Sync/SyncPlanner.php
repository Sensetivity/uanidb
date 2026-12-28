<?php

namespace App\Services\Sync;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Jobs\DownloadAnimeImagesJob;
use App\Jobs\ImportAnimeJob;
use App\Jobs\ImportCharactersStaffJob;
use App\Jobs\ImportEpisodesJob;
use App\Models\Anime;

class SyncPlanner
{
    /**
     * The scheduler supplies counts, poster availability and recent attempts.
     *
     * @return list<class-string>
     */
    public function jobsFor(Anime $anime): array
    {
        $lastSync = $anime->last_synced_at;
        $now = now();
        if ($lastSync === null
            || $lastSync->diffInDays($now) >= config('services.anime_import.sync.full_resync_days', 14)
            || ($anime->status === AnimeStatusEnum::AIRING && $lastSync->diffInHours($now) >= config('services.anime_import.sync.airing_resync_hours', 6))
            || ($anime->status === AnimeStatusEnum::NOT_YET_AIRED && $lastSync->diffInDays($now) >= 3)
        ) {
            return [ImportAnimeJob::class];
        }

        /** @var array<class-string, string|null> $details */
        $details = [
            ImportEpisodesJob::class => $anime->type->supportsEpisodes() && $anime->episodes_count === 0 ? 'recent_episodes' : null,
            ImportCharactersStaffJob::class => $anime->characters_count === 0 ? 'recent_characters' : null,
            DownloadAnimeImagesJob::class => !$anime->getAttribute('has_main_poster') ? 'recent_images' : null,
        ];

        return array_values(collect($details)
            ->filter()
            ->reject(fn (string $attempt): bool => (bool) $anime->getAttribute($attempt))
            ->keys()
            ->all());
    }
}
