<?php

namespace App\Models;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ID of an anime on another site. One anime can have several IDs on a site, and several anime can share one.
 *
 * @property int $id
 * @property int $anime_id
 * @property AnimeExternalSiteEnum $site
 * @property string $external_id Number, or a slug on Anime-Planet
 * @property ExternalIdSourceEnum $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Anime $anime
 */
class AnimeExternalId extends Model
{
    protected $guarded = ['id'];
    private ?bool $isShared = null;

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    /**
     * Whether another anime has the same ID. The answer is kept: lists and episode imports ask for it many times.
     */
    public function isShared(): bool
    {
        return $this->isShared ??= self::query()
            ->where('site', $this->site)
            ->where('external_id', $this->external_id)
            ->where('anime_id', '!=', $this->anime_id)
            ->whereHas('anime')
            ->exists();
    }

    public function url(): string
    {
        return $this->site->url($this->external_id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'site' => AnimeExternalSiteEnum::class,
            'source' => ExternalIdSourceEnum::class,
        ];
    }
}
