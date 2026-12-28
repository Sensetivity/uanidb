<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;

/**
 * Everything one page of a source says about an anime.
 */
readonly class SourceRecord
{
    public const SCHEMA_VERSION = 1;

    /**
     * @param list<string> $linkedRecords
     * @param list<string> $titlesUk
     * @param list<string> $titlesOriginal
     * @param list<int> $seasons
     * @param list<EpisodeTitle> $episodes
     * @param list<AudioTrack> $audio
     * @param list<SubtitleTrack> $subtitles
     * @param list<string> $translators
     * @param list<RecordWarning> $warnings
     */
    public function __construct(
        public string $id,
        public UkDataSourceEnum $source,
        public string $url,
        public ?string $section,
        public string $fetchedAt,
        public ?int $malId = null,
        public ?int $anidbId = null,
        public ?string $imdbId = null,
        public ?AnimeTypeEnum $type = null,
        public array $linkedRecords = [],
        public array $titlesUk = [],
        public array $titlesOriginal = [],
        public ?int $yearFrom = null,
        public ?int $yearTo = null,
        public array $seasons = [],
        public ?string $description = null,
        public ?int $episodesAvailable = null,
        public ?int $episodesTotal = null,
        public array $episodes = [],
        public ?bool $hasUkrainianDub = null,
        public ?bool $hasUkrainianSubtitles = null,
        public array $audio = [],
        public array $subtitles = [],
        public array $translators = [],
        public array $warnings = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            source: UkDataSourceEnum::from($data['source']),
            url: $data['url'],
            section: $data['section'],
            fetchedAt: $data['fetched_at'],
            malId: $data['mal_id'],
            anidbId: $data['anidb_id'],
            imdbId: $data['imdb_id'],
            type: $data['type'] === null ? null : AnimeTypeEnum::fromSlug($data['type']),
            linkedRecords: $data['linked_records'],
            titlesUk: $data['titles_uk'],
            titlesOriginal: $data['titles_original'],
            yearFrom: $data['year_from'],
            yearTo: $data['year_to'],
            seasons: $data['seasons'],
            description: $data['description'],
            episodesAvailable: $data['episodes_available'],
            episodesTotal: $data['episodes_total'],
            episodes: array_map(EpisodeTitle::fromArray(...), array_values($data['episodes'])),
            hasUkrainianDub: $data['has_ukrainian_dub'],
            hasUkrainianSubtitles: $data['has_ukrainian_subtitles'],
            audio: array_map(AudioTrack::fromArray(...), array_values($data['audio'])),
            subtitles: array_map(SubtitleTrack::fromArray(...), array_values($data['subtitles'])),
            translators: $data['translators'],
            warnings: array_map(RecordWarning::fromArray(...), array_values($data['warnings'])),
        );
    }

    /**
     * Identifies the content, so that an override can tell when its page has changed.
     */
    public function hash(): string
    {
        return hash('xxh128', (string) json_encode($this->content(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'id' => $this->id,
            'source' => $this->source->value,
            'url' => $this->url,
            'section' => $this->section,
            'fetched_at' => $this->fetchedAt,
            'record_hash' => $this->hash(),
            ...$this->content(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function content(): array
    {
        return [
            'mal_id' => $this->malId,
            'anidb_id' => $this->anidbId,
            'imdb_id' => $this->imdbId,
            'type' => $this->type?->slug(),
            'linked_records' => $this->linkedRecords,
            'titles_uk' => $this->titlesUk,
            'titles_original' => $this->titlesOriginal,
            'year_from' => $this->yearFrom,
            'year_to' => $this->yearTo,
            'seasons' => $this->seasons,
            'description' => $this->description,
            'episodes_available' => $this->episodesAvailable,
            'episodes_total' => $this->episodesTotal,
            'episodes' => array_map(static fn (EpisodeTitle $episode): array => $episode->toArray(), $this->episodes),
            'has_ukrainian_dub' => $this->hasUkrainianDub,
            'has_ukrainian_subtitles' => $this->hasUkrainianSubtitles,
            'audio' => array_map(static fn (AudioTrack $track): array => $track->toArray(), $this->audio),
            'subtitles' => array_map(static fn (SubtitleTrack $track): array => $track->toArray(), $this->subtitles),
            'translators' => $this->translators,
            'warnings' => array_map(static fn (RecordWarning $warning): array => $warning->toArray(), $this->warnings),
        ];
    }
}
