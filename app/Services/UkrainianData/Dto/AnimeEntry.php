<?php

namespace App\Services\UkrainianData\Dto;

use App\Domain\Catalog\Enums\AnimeTypeEnum;

/**
 * One season or film with all translation variants found in the sources.
 */
class AnimeEntry
{
    /**
     * @param list<string> $titlesOriginal
     * @param list<array{text: string, sources: list<string>}> $titlesUk
     * @param list<array{text: string, sources: list<string>}> $descriptionsUk
     * @param list<array{number: int, titles_uk: list<array{text: string, sources: list<string>}>}> $episodes
     * @param list<array{name: string, episodes_count: int|null, sources: list<string>}> $dubTeams
     * @param list<array{name: string, episodes_count: int|null, sources: list<string>}> $subtitleTeams
     * @param list<array<string, mixed>> $releases
     * @param list<array{key: string, reason: string}> $possibleMatches
     * @param list<RecordWarning> $warnings
     */
    public function __construct(
        public string $key,
        public ?int $malId = null,
        public ?string $malIdSource = null,
        public ?int $anidbId = null,
        public ?string $imdbId = null,
        public ?AnimeTypeEnum $type = null,
        public ?int $year = null,
        public int $season = 1,
        public bool $seasonAssumed = false,
        public array $titlesOriginal = [],
        public array $titlesUk = [],
        public array $descriptionsUk = [],
        public ?int $episodesTotal = null,
        public array $episodes = [],
        public ?bool $hasUkrainianDub = null,
        public ?bool $hasUkrainianSubtitles = null,
        public array $dubTeams = [],
        public array $subtitleTeams = [],
        public array $releases = [],
        public array $possibleMatches = [],
        public array $warnings = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => SourceRecord::SCHEMA_VERSION,
            'key' => $this->key,
            'mal_id' => $this->malId,
            'mal_id_source' => $this->malIdSource,
            'anidb_id' => $this->anidbId,
            'imdb_id' => $this->imdbId,
            'type' => $this->type?->slug(),
            'year' => $this->year,
            'season' => $this->season,
            'season_assumed' => $this->seasonAssumed,
            'titles_original' => $this->titlesOriginal,
            'titles_uk' => $this->titlesUk,
            'descriptions_uk' => $this->descriptionsUk,
            'episodes_total' => $this->episodesTotal,
            'episodes' => $this->episodes,
            'has_ukrainian_dub' => $this->hasUkrainianDub,
            'has_ukrainian_subtitles' => $this->hasUkrainianSubtitles,
            'dub_teams' => $this->dubTeams,
            'subtitle_teams' => $this->subtitleTeams,
            'releases' => $this->releases,
            'possible_matches' => $this->possibleMatches,
            'warnings' => array_map(static fn (RecordWarning $warning): array => $warning->toArray(), $this->warnings),
        ];
    }
}
