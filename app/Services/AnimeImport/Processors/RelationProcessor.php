<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Models\Anime;

interface RelationProcessor
{
    /**
     * Apply the supplied collection in the caller's transaction.
     * Missing or empty collections must preserve stored data.
     */
    public function sync(Anime $anime, AnimeFullDto $dto): void;
}
