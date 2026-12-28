<?php

namespace App\Domain\AnimeDescriptions\Enums;

enum ProblemOriginEnum: string
{
    case Agent = 'agent';
    case Automatic = 'automatic';
}
