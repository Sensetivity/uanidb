<?php

namespace App\Domain\AnimeDescriptions\Franchise;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Models\AnimeDescription;
use Illuminate\Database\Eloquent\Builder;

/**
 * Names already used in the same franchise, so that a hero is called the same in every season.
 */
class NameGlossary
{
    public function __construct(private readonly FranchiseFinder $franchise) {}

    /**
     * Approved names go first. Unapproved ones are taken only from the same batch.
     *
     * @return list<array{use: string, who: string, variants: list<string>}>
     */
    public function for(AnimeDescription $description): array
    {
        $approved = [DescriptionStatusEnum::Approved, DescriptionStatusEnum::Published];
        $descriptions = AnimeDescription::query()
            ->whereKeyNot($description->id)
            ->whereIn('anime_id', [$description->anime_id, ...$this->franchise->ids($description->anime)])
            ->whereNotNull('names')
            ->where(static fn (Builder $query) => $query
                ->whereIn('status', $approved)
                ->orWhere(static fn (Builder $same) => $same
                    ->where('batch_id', $description->batch_id)
                    ->whereIn('status', [DescriptionStatusEnum::InReview, DescriptionStatusEnum::Returned])))
            ->latest('id')
            ->get()
            ->sortByDesc(static fn (AnimeDescription $item): bool => in_array($item->status, $approved, true));
        $glossary = [];
        $known = [];

        foreach ($descriptions as $item) {
            foreach ($item->names ?? [] as $name) {
                $forms = array_map(mb_strtolower(...), [$name['use'], ...$name['variants']]);

                if (array_intersect($forms, $known) === []) {
                    $glossary[] = $name;
                    $known = [...$known, ...$forms];
                }
            }
        }

        return $glossary;
    }
}
