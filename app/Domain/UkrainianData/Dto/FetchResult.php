<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\UkDataSourceEnum;

/**
 * Outcome of collecting one source.
 */
class FetchResult
{
    /**
     * @param list<string> $found Identifiers of all pages that matched the request
     * @param list<array{id: string|null, message: string}> $errors
     * @param string|null $stopped Why the source was left before the end
     * @param string|null $notice Explanation for the user when nothing could be searched
     */
    public function __construct(
        public readonly UkDataSourceEnum $source,
        public int $downloaded = 0,
        public int $unchanged = 0,
        public array $found = [],
        public array $errors = [],
        public ?string $stopped = null,
        public ?string $notice = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'finished_at' => now()->toIso8601String(),
            'downloaded' => $this->downloaded,
            'unchanged' => $this->unchanged,
            'failed' => count($this->errors),
            'stopped' => $this->stopped,
            'errors' => $this->errors,
        ];
    }
}
