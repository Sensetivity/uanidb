<?php

namespace App\Models;

use App\Models\Builders\CharacterBuilder;
use Carbon\Carbon;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Class Character
 *
 * @package App\Models
 *
 * @property int $id
 * @property int|null $mal_id MyAnimeList ID
 * @property string $name Character's name
 * @property string $slug URL-friendly name
 * @property string|null $japanese_name Character's name in Japanese
 * @property string|null $about Character description/biography
 * @property string|null $source_image_url Original image URL from API
 * @property Carbon|null $details_synced_at When MAL details were last imported
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 *
 * @property-read Collection|Anime[] $animes Anime series featuring this character
 * @property-read Collection|Person[] $voiceActors Voice actors for this character
 * @property-read Collection|Review[] $reviews Reviews of this character
 * @property-read string|null $image_display_url Display image URL
 * @property-read MediaCollection<int, Media> $media All media
 *
 * @method static CharacterBuilder query()
 */
class Character extends BaseModel implements HasMedia
{
    /** @use HasFactory<\Database\Factories\CharacterFactory> */
    use HasFactory;

    use InteractsWithMedia;
    use LogsActivity;
    use Sluggable;
    use SoftDeletes;

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'mal_id' => 'integer',
        'details_synced_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['id'];

    /**
     * Get all anime associated with this character.
     *
     * @return BelongsToMany<Anime, $this>
     */
    public function animes(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_character')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get comments for this character.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['*'])
            ->logOnlyDirty();
    }

    public function newEloquentBuilder($query): CharacterBuilder
    {
        return new CharacterBuilder($query);
    }

    /**
     * Register media collections.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('main_image')
            ->singleFile();
    }

    /**
     * Register media conversions for image processing.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumbnail')
            ->width(100)
            ->height(140)
            ->sharpen(10)
            ->nonQueued(); // @phpstan-ignore method.notFound

        $this->addMediaConversion('medium')
            ->width(225)
            ->height(350)
            ->sharpen(10)
            ->nonQueued(); // @phpstan-ignore method.notFound
    }

    /**
     * Get reviews for this character.
     *
     * @return MorphMany<Review, $this>
     */
    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    /**
     * Return the sluggable configuration array for this model.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
                'onUpdate' => false,
            ]
        ];
    }

    /**
     * Get the voice actors for this character.
     *
     * @return BelongsToMany<Person, $this>
     */
    public function voiceActors(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'character_voice', 'character_id', 'person_id')
            ->withPivot('id', 'anime_id', 'language', 'is_manual')
            ->withTimestamps();
    }

    /**
     * Get the display image URL, preferring media library over image_url.
     *
     * @return Attribute<string|null, never>
     */
    protected function imageDisplayUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->getFirstMediaUrl('main_image') ?: $this->source_image_url);
    }
}
