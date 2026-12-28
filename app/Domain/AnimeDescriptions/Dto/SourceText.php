<?php

namespace App\Domain\AnimeDescriptions\Dto;

use App\Domain\AnimeDescriptions\Enums\DescriptionSourceEnum;

readonly class SourceText
{
    /**
     * @param string|null $relation what a Wikipedia article is about: anime, source or franchise
     * @param list<int> $alsoUsedFor MAL IDs of other anime with the same text
     */
    public function __construct(
        public DescriptionSourceEnum $kind,
        public string $language,
        public string $label,
        public ?string $url,
        public string $text,
        public ?string $relation = null,
        public array $alsoUsedFor = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            DescriptionSourceEnum::from($data['kind']),
            (string) $data['language'],
            (string) $data['label'],
            $data['url'] ?? null,
            (string) $data['text'],
            $data['relation'] ?? null,
            array_values($data['also_used_for'] ?? []),
        );
    }

    /**
     * @return array{kind: string, language: string, label: string, url: string|null, text: string, relation: string|null, also_used_for: list<int>}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'language' => $this->language,
            'label' => $this->label,
            'url' => $this->url,
            'text' => $this->text,
            'relation' => $this->relation,
            'also_used_for' => $this->alsoUsedFor,
        ];
    }
}
