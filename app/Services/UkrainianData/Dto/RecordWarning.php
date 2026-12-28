<?php

namespace App\Services\UkrainianData\Dto;

use App\Enums\DataWarningLevelEnum;

readonly class RecordWarning
{
    public function __construct(
        public string $code,
        public DataWarningLevelEnum $level,
        public string $message,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['code'], DataWarningLevelEnum::from($data['level']), (string) $data['message']);
    }

    /**
     * @return array{code: string, level: string, message: string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'level' => $this->level->value, 'message' => $this->message];
    }
}
