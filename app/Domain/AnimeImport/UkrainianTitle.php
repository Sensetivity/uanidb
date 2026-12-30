<?php

namespace App\Domain\AnimeImport;

final class UkrainianTitle
{
    /**
     * AniDB writes a backtick instead of an apostrophe, the rest of the catalog uses ’.
     */
    public static function normalize(string $title): string
    {
        return str_replace('`', '’', $title);
    }
}
