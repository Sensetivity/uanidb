<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\SubtitleKindEnum;

readonly class SubtitleTrack
{
    public function __construct(
        public ?string $language,
        public ?SubtitleKindEnum $kind = null,
        public ?string $format = null,
        public ?string $team = null,
        public ?int $episodesCount = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['language'] ?? null,
            SubtitleKindEnum::tryFrom($data['kind'] ?? ''),
            $data['format'] ?? null,
            $data['team'] ?? null,
            $data['episodes_count'] ?? null,
        );
    }

    /**
     * Tracks that translate only on-screen signs do not count as subtitles.
     */
    public function isUkrainianSubtitle(): bool
    {
        return $this->language === 'uk' && $this->kind !== SubtitleKindEnum::Signs;
    }

    /**
     * @return array{language: string|null, kind: string|null, format: string|null, team: string|null, episodes_count: int|null}
     */
    public function toArray(): array
    {
        return [
            'language' => $this->language,
            'kind' => $this->kind?->value,
            'format' => $this->format,
            'team' => $this->team,
            'episodes_count' => $this->episodesCount,
        ];
    }
}
