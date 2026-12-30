<?php

namespace App\Models;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $anime_id
 * @property string $title
 * @property string $language ISO language code (e.g., 'en', 'ja', 'uk')
 * @property AnimeTitleTypeEnum $source
 * @property bool $is_primary Chosen by a person as the Ukrainian title to show
 *@property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Anime $anime
 */
class AnimeTitle extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use HasFactory;

    protected $guarded = ['id'];

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    /**
     * Only a Ukrainian title can be the primary one.
     */
    protected static function booted(): void
    {
        static::saving(static function (self $title): void {
            if ($title->is_primary && $title->language !== 'uk') {
                $title->is_primary = false;
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'anime_id'   => 'integer',
            'is_primary' => 'boolean',
            'source'     => AnimeTitleTypeEnum::class,
        ];
    }
}
