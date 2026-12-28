<?php

namespace App\Domain\Catalog\Seasons;

use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Models\Season;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final readonly class SeasonPeriod
{
    public function __construct(
        public int $year,
        public SeasonOfYearEnum $season,
    ) {}

    public function endDate(): string
    {
        return $this->firstDay()->lastOfQuarter()->toDateString();
    }

    public static function fromDate(CarbonInterface $date): self
    {
        return new self($date->year, SeasonOfYearEnum::from($date->quarter));
    }

    public static function fromIndex(int $index): self
    {
        return new self(intdiv($index, 4), SeasonOfYearEnum::from($index % 4 + 1));
    }

    public static function fromSeason(Season $season): self
    {
        return new self($season->year, $season->season_of_year);
    }

    /**
     * Position on a continuous timeline, so that neighbouring seasons differ by one.
     */
    public function index(): int
    {
        return $this->year * 4 + $this->season->value - 1;
    }

    public function startDate(): string
    {
        return $this->firstDay()->toDateString();
    }

    private function firstDay(): CarbonImmutable
    {
        return CarbonImmutable::createStrict($this->year, ($this->season->value - 1) * 3 + 1, 1)->startOfDay();
    }
}
