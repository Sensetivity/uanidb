<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\DubTypeEnum;

readonly class AudioTrack
{
    /**
     * @param list<string> $members
     */
    public function __construct(
        public ?string $language,
        public ?DubTypeEnum $type = null,
        public ?string $typeText = null,
        public ?string $team = null,
        public array $members = [],
        public ?int $episodesCount = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['language'] ?? null,
            DubTypeEnum::tryFrom($data['type'] ?? ''),
            $data['type_text'] ?? null,
            $data['team'] ?? null,
            $data['members'] ?? [],
            $data['episodes_count'] ?? null,
        );
    }

    public function isUkrainianDub(): bool
    {
        return $this->language === 'uk' && $this->type !== DubTypeEnum::Original;
    }

    /**
     * @return array{language: string|null, type: string|null, type_text: string|null, team: string|null, members: list<string>, episodes_count: int|null}
     */
    public function toArray(): array
    {
        return [
            'language' => $this->language,
            'type' => $this->type?->value,
            'type_text' => $this->typeText,
            'team' => $this->team,
            'members' => $this->members,
            'episodes_count' => $this->episodesCount,
        ];
    }
}
