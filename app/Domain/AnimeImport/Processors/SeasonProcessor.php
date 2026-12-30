<?php

namespace App\Domain\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Domain\Catalog\Seasons\SeasonPeriod;
use App\Models\Anime;

class SeasonProcessor implements RelationProcessor
{
    public function __construct(private readonly AnimeSeasonLinker $linker = new AnimeSeasonLinker()) {}

    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $season = SeasonOfYearEnum::fromString((string) $dto->anime->season);
        $year   = $dto->anime->year;

        // Until the first import from MAL ends, the premiere can only come from a less exact source.
        $this->linker->syncPremiere($anime, $season && $year ? new SeasonPeriod($year, $season) : null, replaceKnown: $anime->last_synced_at === null);
        $this->linker->extendContinuing($anime);
    }
}
