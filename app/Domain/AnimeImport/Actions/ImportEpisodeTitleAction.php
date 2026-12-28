<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class ImportEpisodeTitleAction
{
    public function __construct(private readonly TitleImportProvider $provider) {}

    /** @param list<int>|null $episodeIds */
    public function forAnime(Anime $anime, bool $force = false, ?array $episodeIds = null): int
    {
        $imported = 0;
        $processed = 0;

        Episode::query()
            ->where('anime_id', $anime->id)
            ->when($episodeIds !== null, fn ($query) => $query->whereKey($episodeIds))
            ->with('anime')
            ->chunkById(100, function (Collection $episodes) use ($anime, $force, &$imported, &$processed): void {
                foreach ($episodes as $episode) {
                    if ($this->handle($episode, $force)) {
                        $imported++;
                    }
                }

                $processed += $episodes->count();
                Log::info("Imported {$imported}/{$processed} episode titles so far for anime {$anime->id}.");
            });

        return $imported;
    }

    /**
     * Import Ukrainian episode title from the provider.
     * Skips if already set unless $force is true.
     */
    public function handle(Episode $episode, bool $force = false): bool
    {
        if (!$force && ! empty($episode->title_uk)) {
            return false;
        }

        $dto = $this->provider->getEpisodeUkTitle($episode);

        if ($dto === null) {
            return false;
        }

        $episode->update(['title_uk' => $dto->titleUk]);

        Log::info("Imported Ukrainian episode title for anime {$episode->anime_id} ep.{$episode->number}");

        return true;
    }
}
