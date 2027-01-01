<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $anime_id
 * @property string $name
 * @property string $url
 * @property bool $is_manual Added or changed by a person, so the MAL import keeps it
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Anime $anime
 */
class AnimeExternalLink extends Model
{
    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_manual' => 'boolean',
    ];

    protected $guarded = ['id'];

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    public function label(): string
    {
        return match ($this->name) {
            'Official Site' => 'Офіційний сайт',
            'Wikipedia' => 'Вікіпедія (' . Str::before((string) parse_url($this->url, PHP_URL_HOST), '.') . ')',
            default => $this->name,
        };
    }
}
