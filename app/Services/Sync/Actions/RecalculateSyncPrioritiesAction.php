<?php

namespace App\Services\Sync\Actions;

use App\Contracts\Services\Sync\PriorityCalculator;
use App\Domain\Watchlist\Enums\WatchlistStatusEnum;
use App\Models\Anime;
use Illuminate\Support\Facades\DB;

class RecalculateSyncPrioritiesAction
{
    public function __construct(
        private readonly PriorityCalculator $calculator,
    ) {}

    public function handle(bool $persist = true): int
    {
        $count = 0;

        // Get watchlist counts per anime (watching + plan_to_watch)
        $watchlistCounts = DB::table('user_anime_lists')
            ->whereIn('status', [WatchlistStatusEnum::WATCHING->value, WatchlistStatusEnum::PLAN_TO_WATCH->value])
            ->groupBy('anime_id')
            ->pluck(DB::raw('COUNT(*) as count'), 'anime_id');

        // Get anime IDs that have media
        $animeWithMedia = DB::table('media')
            ->where('model_type', (new Anime())->getMorphClass())
            ->where('collection_name', 'main_poster')
            ->pluck('model_id')
            ->flip();

        Anime::query()
            ->withCount(['episodes', 'characters'])
            ->chunk(500, function ($animes) use ($watchlistCounts, $animeWithMedia, &$count, $persist): void {
                $count += $animes->count();
                $priorities = $animes->mapWithKeys(fn (Anime $anime): array => [$anime->id => $this->calculator->calculate(
                    $anime,
                    $watchlistCounts[$anime->id] ?? 0,
                    $animeWithMedia->has($anime->id),
                )]);

                if ($persist) {
                    $stored = $animes->pluck('sync_priority', 'id');
                    $this->batchUpdatePriorities($priorities
                        ->reject(static fn (float $priority, int $id): bool => (float) $stored[$id] === $priority)
                        ->all());
                }
            });

        return $count;
    }

    /**
     * Batch update sync_priority for multiple anime in a single query.
     *
     * @param  array<int, float>  $updates  Map of anime ID → new priority
     */
    private function batchUpdatePriorities(array $updates): void
    {
        if ($updates === []) {
            return;
        }

        $cases = [];
        $bindings = [];

        foreach ($updates as $id => $priority) {
            $cases[] = 'WHEN ? THEN ?';
            $bindings[] = $id;
            $bindings[] = $priority;
        }

        $ids = array_keys($updates);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $bindings = array_merge($bindings, $ids);

        DB::update(
            'UPDATE animes SET sync_priority = CASE id ' . implode(' ', $cases) . ' END WHERE id IN (' . $placeholders . ')',
            $bindings,
        );
    }
}
