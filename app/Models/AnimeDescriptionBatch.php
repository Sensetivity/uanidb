<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\AnimeDescriptionBatchFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Anime chosen together for new descriptions. It is finished when all of them are.
 *
 * @property int $id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AnimeDescription> $descriptions
 * @property-read User|null $user
 */
class AnimeDescriptionBatch extends Model
{
    /** @use HasFactory<AnimeDescriptionBatchFactory> */
    use HasFactory;

    /** @var array<string> */
    protected $guarded = ['id'];

    /**
     * @return HasMany<AnimeDescription, $this>
     */
    public function descriptions(): HasMany
    {
        return $this->hasMany(AnimeDescription::class, 'batch_id');
    }

    public function isFinished(): bool
    {
        return $this->descriptions()->unfinished()->doesntExist();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
