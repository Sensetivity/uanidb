<?php

namespace App\Services\UkrainianData\Dto;

readonly class EpisodeTitle
{
    public function __construct(
        public ?int $season,
        public int $number,
        public string $title,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['season'] ?? null, (int) $data['number'], (string) $data['title']);
    }

    /**
     * @return array{season: int|null, number: int, title: string}
     */
    public function toArray(): array
    {
        return ['season' => $this->season, 'number' => $this->number, 'title' => $this->title];
    }
}
