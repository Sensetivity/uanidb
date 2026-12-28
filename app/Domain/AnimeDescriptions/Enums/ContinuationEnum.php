<?php

namespace App\Domain\AnimeDescriptions\Enums;

/**
 * Whether an anime continues another one. The agent treats "unknown" as a sequel, to avoid spoilers.
 */
enum ContinuationEnum: string
{
    case First = 'first';
    case Sequel = 'sequel';
    case Unknown = 'unknown';
}
