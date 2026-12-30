<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Models\Anime;
use App\Models\AnimeTitle;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The Ukrainian title a person chose to show instead of the automatic choice.
 */
class PrimaryTitle
{
    public function clear(AnimeTitle $title): void
    {
        AnimeTitle::query()->whereKey($title->id)->update(['is_primary' => false]);
    }

    public function mark(AnimeTitle $title): void
    {
        DB::transaction(static function () use ($title): void {
            Anime::withTrashed()->whereKey($title->anime_id)->lockForUpdate()->firstOrFail();
            $title = AnimeTitle::query()->findOrFail($title->id);

            if ($title->language !== 'uk') {
                throw new InvalidArgumentException('Only a Ukrainian title can be primary.');
            }

            AnimeTitle::query()
                ->where('anime_id', $title->anime_id)
                ->whereKeyNot($title->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            // The next import replaces MAL titles, so a chosen one gets another type.
            $title->update([
                'is_primary' => true,
                'source'     => $title->source === AnimeTitleTypeEnum::Jikan ? AnimeTitleTypeEnum::Syn : $title->source,
            ]);
        });
    }
}
