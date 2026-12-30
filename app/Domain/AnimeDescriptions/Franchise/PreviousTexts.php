<?php

namespace App\Domain\AnimeDescriptions\Franchise;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Models\Anime;
use App\Models\AnimeDescription;
use Illuminate\Database\Eloquent\Builder;

/**
 * Descriptions of earlier parts, so that a sequel does not tell the same again.
 */
class PreviousTexts
{
    /** The latest parts are the ones a sequel repeats. */
    private const int LIMIT = 3;

    public function __construct(private readonly FranchiseFinder $franchise) {}

    /**
     * A text that waits for publishing is newer than the one on the site. Unapproved ones are taken only from the same batch.
     *
     * @return list<array{title: string, text: string}> the oldest part first
     */
    public function for(AnimeDescription $description): array
    {
        $parts = $this->franchise->previousParts($description->anime);
        $waiting = AnimeDescription::query()
            ->whereIn('anime_id', $parts->modelKeys())
            ->whereNotNull('text')
            ->where(static fn (Builder $query) => $query
                ->where('status', DescriptionStatusEnum::Approved)
                ->orWhere(static fn (Builder $same) => $same
                    ->where('batch_id', $description->batch_id)
                    ->whereIn('status', [DescriptionStatusEnum::InReview, DescriptionStatusEnum::Returned])))
            ->pluck('text', 'anime_id');

        $texts = $parts
            ->map(static fn (Anime $part): array => ['title' => $part->title, 'text' => (string) ($waiting[$part->id] ?? $part->synopsis_uk)])
            ->filter(static fn (array $part): bool => filled($part['text']));

        return array_slice(array_values($texts->all()), -self::LIMIT);
    }
}
