<?php

namespace App\Services\AnimeImport\Processors;

use App\Dto\AnimeFullDto;
use App\Enums\SeasonOfYearEnum;
use App\Models\Anime;
use App\Services\Seasons\AnimeSeasonLinker;
use App\Services\Seasons\SeasonPeriod;

class SeasonProcessor implements RelationProcessor
{
    public function __construct(private readonly AnimeSeasonLinker $linker = new AnimeSeasonLinker()) {}

    public function clear(Anime $anime): void
    {
        $anime->seasons()->detach();
    }

    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $season = SeasonOfYearEnum::fromString((string) $dto->anime->season);
        $year   = $dto->anime->year;

        $this->linker->syncPremiere($anime, $season && $year ? new SeasonPeriod($year, $season) : null);
        $this->linker->extendContinuing($anime);
    }
}
