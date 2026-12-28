<?php

namespace App\Domain\AnimeImport\Contracts;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Dto\PersonDto;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\AnimeImport\Dto\PromotionVideoDto;

interface AnimeDataProvider
{
    /**
     * Get anime by ID from the API.
     *
     * @param int $id The API-specific ID of the anime
     */
    public function getAnime(int $id): ?AnimeDto;

    /**
     * Get characters for an anime.
     *
     * @return array<CharacterDto>
     */
    public function getAnimeCharacters(int $id): array;

    /**
     * Return the complete episode list. An incomplete page sequence must fail
     * because callers may remove local episodes absent from the result.
     *
     * @return array<EpisodeDto>
     */
    public function getAnimeEpisodes(int $id): array;

    /**
     * Get staff for an anime.
     *
     * @return array<PersonDto>
     */
    public function getAnimeStaff(int $id): array;

    /**
     * Get promotion videos for an anime.
     *
     * @return array<PromotionVideoDto>
     */
    public function getAnimeVideos(int $id): array;

    /**
     * Get a character's profile, or null when it does not exist.
     */
    public function getCharacterDetails(int $id): ?ProfileDetailsDto;

    /**
     * Get an episode with its synopsis and duration, or null when it does not exist.
     */
    public function getEpisodeDetails(int $animeId, int $episodeId): ?EpisodeDto;

    /**
     * Get a person's profile, or null when it does not exist.
     */
    public function getPersonDetails(int $id): ?ProfileDetailsDto;

    /**
     * Get seasonal anime.
     *
     * @param int $year Year
     * @param string $season Season name (winter, spring, summer, fall)
     * @param int $page Page number
     * @return array<AnimeDto>
     */
    public function getSeasonalAnime(int $year, string $season, int $page = 1): array;

    /**
     * Get a studio's profile, or null when it does not exist.
     */
    public function getStudioDetails(int $id): ?ProfileDetailsDto;

    /**
     * Get top anime.
     *
     * @param string $type Type of ranking (all, airing, upcoming, tv, movie, ova, special)
     * @param int $page Page number
     * @return array<AnimeDto>
     */
    public function getTopAnime(string $type = 'all', int $page = 1): array;

    /**
     * Search for anime.
     *
     * @param string $query Search query
     * @param int $page Page number
     * @return array<AnimeDto>
     */
    public function searchAnime(string $query, int $page = 1): array;
}
