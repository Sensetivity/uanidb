<?php

namespace App\Services\AnimeImport;

use App\Dto\AnimeDto;
use App\Dto\AnimeFullDto;
use App\Dto\CharacterDto;
use App\Dto\EpisodeDto;
use App\Dto\PersonDto;
use App\Dto\PromotionVideoDto;
use App\Models\Anime;

class PartialAnimeData
{
    /**
     * @param array<EpisodeDto> $episodes
     * @param array<CharacterDto> $characters
     * @param array<PersonDto> $staff
     * @param array<PromotionVideoDto> $promotionVideos
     */
    public static function forExisting(
        Anime $anime,
        array $episodes = [],
        array $characters = [],
        array $staff = [],
        array $promotionVideos = [],
    ): AnimeFullDto {
        $animeDto = new AnimeDto(
            malId: $anime->mal_id,
            title: $anime->title,
            type: $anime->type,
        );

        return new AnimeFullDto(
            anime: $animeDto,
            episodes: $episodes,
            characters: $characters,
            staff: $staff,
            promotionVideos: $promotionVideos,
        );
    }
}
