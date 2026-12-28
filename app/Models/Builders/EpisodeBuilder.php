<?php

namespace App\Models\Builders;

use App\Models\Episode;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Episode>
 */
class EpisodeBuilder extends Builder
{
    private const int SYNOPSIS_DELAY_DAYS = 7;

    /**
     * Limit to unchecked episodes. MAL adds synopses some time after airing, so recent episodes wait.
     */
    public function pendingDetails(): self
    {
        return $this->whereNull('details_synced_at')
            ->withMissingDetails()
            ->where(fn (self $episodes) => $episodes
                ->whereNull('aired')
                ->orWhere('aired', '<=', now()->subDays(self::SYNOPSIS_DELAY_DAYS)->toDateString()));
    }

    /**
     * Limit to MAL episodes without a synopsis or duration.
     */
    public function withMissingDetails(): self
    {
        return $this->where('mal_id', '>', 0)
            ->whereHas('anime')
            ->where(fn (self $episodes) => $episodes
                ->whereNull('synopsis')
                ->orWhere('synopsis', '')
                ->orWhereNull('duration'));
    }
}
