<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\DataWarningLevelEnum;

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

    public static function noDescription(): self
    {
        return new self('no_description', DataWarningLevelEnum::Info, 'Немає опису');
    }

    public static function noEpisodeTitles(string $message = 'Немає назв серій'): self
    {
        return new self('no_episode_titles', DataWarningLevelEnum::Info, $message);
    }

    public static function noOriginalTitle(): self
    {
        return new self('no_original_title', DataWarningLevelEnum::Info, 'Немає оригінальної назви');
    }

    /**
     * @return array{code: string, level: string, message: string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'level' => $this->level->value, 'message' => $this->message];
    }
}
