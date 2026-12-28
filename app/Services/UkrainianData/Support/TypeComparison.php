<?php

namespace App\Services\UkrainianData\Support;

use App\Domain\Catalog\Enums\AnimeTypeEnum;

class TypeComparison
{
    /**
     * Whether two pages cannot describe the same anime.
     *
     * TV and ONA do not contradict each other: sources often call any series with a season number a TV series.
     */
    public static function contradicts(?AnimeTypeEnum $first, ?int $firstEpisodes, ?AnimeTypeEnum $second, ?int $secondEpisodes): bool
    {
        if ($first !== null && $second !== null) {
            $series = [AnimeTypeEnum::TV, AnimeTypeEnum::ONA];

            return $first !== $second && ! (in_array($first, $series, true) && in_array($second, $series, true));
        }

        return ($first === AnimeTypeEnum::MOVIE && $secondEpisodes > 1) || ($second === AnimeTypeEnum::MOVIE && $firstEpisodes > 1);
    }
}
