<?php

namespace App\Domain\AnimeImport\Enums;

enum CompletionResultEnum: string
{
    case Adult = 'adult';
    case Completed = 'completed';
    case Failed = 'failed';
    case NotFound = 'not_found';
}
