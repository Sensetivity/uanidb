<?php

namespace App\Domain\AnimeDescriptions\Enums;

/**
 * Whether a fact is about this very anime or was already told by an earlier part.
 */
enum FactPartEnum: string
{
    case Before = 'before';
    case New = 'new';
}
