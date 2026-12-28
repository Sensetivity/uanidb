<?php

namespace App\Domain\AnimeDescriptions\Dto;

use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;

readonly class DescriptionProblem
{
    /**
     * @param string $textHash the version of the text in which the problem was found
     */
    public function __construct(
        public ProblemTypeEnum $type,
        public bool $serious,
        public string $quote,
        public string $comment,
        public string $fix,
        public ProblemOriginEnum $origin,
        public string $textHash,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            ProblemTypeEnum::from($data['type']),
            (bool) $data['serious'],
            (string) $data['quote'],
            (string) $data['comment'],
            (string) $data['fix'],
            ProblemOriginEnum::from($data['origin']),
            (string) $data['text_hash'],
        );
    }

    /**
     * @param list<array<string, mixed>> $problems as they are saved in the database
     */
    public static function hasSerious(array $problems): bool
    {
        return in_array(true, array_column($problems, 'serious'), true);
    }

    /**
     * @return array{type: string, serious: bool, quote: string, comment: string, fix: string, origin: string, text_hash: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'serious' => $this->serious,
            'quote' => $this->quote,
            'comment' => $this->comment,
            'fix' => $this->fix,
            'origin' => $this->origin->value,
            'text_hash' => $this->textHash,
        ];
    }
}
