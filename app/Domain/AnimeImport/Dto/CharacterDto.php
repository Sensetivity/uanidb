<?php

namespace App\Domain\AnimeImport\Dto;

use App\Domain\Catalog\Enums\CharacterRoleEnum;

readonly class CharacterDto
{
    /**
     * @param array<VoiceActorDto> $voiceActors
     */
    public function __construct(
        public int $malId,
        public string $name,
        public ?string $imageUrl = null,
        public CharacterRoleEnum $role = CharacterRoleEnum::Supporting,
        public array $voiceActors = [],
    ) {}
}
