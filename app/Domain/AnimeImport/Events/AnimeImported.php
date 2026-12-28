<?php

namespace App\Domain\AnimeImport\Events;

use App\Models\Anime;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The main data of an anime was saved. Episodes, characters and images may still be on the way.
 */
final class AnimeImported
{
    use Dispatchable;

    public function __construct(public readonly Anime $anime) {}
}
