<?php

namespace App\Models;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use App\Models\Builders\AnimeBuilder;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Cocur\Slugify\Slugify;
use Cviebrock\EloquentSluggable\Sluggable;
use Database\Factories\AnimeFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Class Anime
 *
 * @package App\Models
 *
 * @property int $id
 * @property int $mal_id MyAnimeList ID
 * @property int|null $anidb_id AniDB ID
 * @property string $title Main title
 * @property string $slug URL friendly title
 * @property string|null $synopsis English synopsis
 * @property string|null $synopsis_uk Ukrainian synopsis
 * @property int|null $synopsis_uk_description_id AI description the Ukrainian synopsis was made from
 * @property AnimeTypeEnum $type Anime type (TV, Movie, OVA, etc.)
 * @property int|null $episode_count Number of episodes
 * @property AnimeStatusEnum $status Airing status
 * @property Carbon|null $aired_from Start airing date
 * @property Carbon|null $aired_to End airing date
 * @property bool|null $aired_unknown Whether airing date is unknown
 * @property string|null $aired_string String representation of airing dates
 * @property string|null $broadcast Broadcast day and time
 * @property SourceTypeEnum|null $source_type Source material type
 * @property int|null $duration Duration in minutes
 * @property AnimeRatingEnum|null $rating Age rating
 * @property float|null $score Average user score
 * @property int|null $rank Popularity rank
 * @property float|null $popularity MAL popularity rank, 1 is the most popular
 * @property string|null $source_image_url Original image URL from API
 * @property Carbon|null $last_synced_at When last successfully synced from API
 * @property Carbon|null $sources_collected_at When sources for its description were last looked for
 * @property bool $sources_deferred Whether sources for its description are not looked for automatically
 * @property float $sync_priority Cached priority score for sync ordering
 * @property int $failed_sync_count Consecutive sync failures for backoff
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 *
 * @property-read Collection|AnimeTitle[] $titles All titles in different languages
 * @property-read Collection|Episode[] $episodes All episodes
 * @property-read Collection<int, AnimeExternalId> $externalIds IDs on other sites
 * @property-read Collection|Season[] $seasons Seasons the anime belongs to
 * @property-read Collection|Genre[] $genres Genres associated with this anime
 * @property-read Collection|Theme[] $themes Themes associated with this anime
 * @property-read Collection|Character[] $characters Characters in this anime
 * @property-read Collection|Character[] $mainCharacters Main characters in this anime
 * @property-read Collection|Character[] $supportingCharacters Supporting characters in this anime
 * @property-read Collection|Studio[] $studios Studios that produced this anime
 * @property-read Studio|null $mainStudio Main studio that produced this anime
 * @property-read Collection|Studio[] $producers Producers of this anime
 * @property-read Collection|Studio[] $licensors Licensors of this anime
 * @property-read Collection|Person[] $people People associated with this anime
 * @property-read Collection|Anime[] $relatedAnime Related anime series
 * @property-read Collection|Anime[] $sequels Sequel anime series
 * @property-read Collection|Anime[] $prequels Prequel anime series
 * @property-read AnimeDescription|null $synopsisDescription AI description the Ukrainian synopsis was made from
 * @property-read Collection|PromotionVideo[] $promotionVideos Promotional videos
 * @property-read Collection|UserAnimeList[] $userLists Users who have this anime in their lists
 * @property-read Collection|Review[] $reviews Reviews of this anime
 * @property-read Collection|Comment[] $comments Comments on this anime
 * @property-read string|null $poster_url Display poster URL
 * @property-read MediaCollection<int, Media> $media All media
 *
 * @method static AnimeBuilder query()
 */
class Anime extends BaseModel implements HasMedia
{
    /** @use HasFactory<AnimeFactory> */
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
        'aired_from' => 'date',
        'aired_to' => 'date',
        'aired_unknown' => 'boolean',
        'type' => AnimeTypeEnum::class,
        'episode_count' => 'integer',
        'status' => AnimeStatusEnum::class,
        'source_type' => SourceTypeEnum::class,
        'duration' => 'integer',
        'rating' => AnimeRatingEnum::class,
        'score' => 'float',
        'rank' => 'integer',
        'popularity' => 'float',
        'last_synced_at' => 'datetime',
        'sources_collected_at' => 'datetime',
        'sources_deferred' => 'boolean',
        'sync_priority' => 'float',
        'failed_sync_count' => 'integer',
    ];

    /**
     * Why titles cannot be imported from AniDB, or null when they can.
     */
    public function aniDbProblem(): ?string
    {
        return match (true) {
            $this->mainExternalId(AnimeExternalSiteEnum::AniDb) === null => 'Немає AniDB ID',
            $this->importableAniDbId() === null => 'AniDB ID спільний для кількох аніме',
            default => null,
        };
    }

    /**
     * Broadcast day and time in Kyiv and Japan, or null when MAL gives no exact slot.
     *
     * Japan has no daylight saving time, so the Kyiv time depends on the date: the current
     * one for airing anime and the premiere for the rest.
     *
     * @return array{kyiv: string, japan: string}|null
     */
    public function broadcastSchedule(): ?array
    {
        if (! preg_match('/^(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)days? at (\d{1,2}):(\d{2}) \(JST\)$/i', $this->broadcast ?? '', $slot)) {
            return null;
        }

        $date = $this->status === AnimeStatusEnum::AIRING || ! $this->aired_from
            ? CarbonImmutable::now('Asia/Tokyo')
            : CarbonImmutable::parse($this->aired_from->toDateString(), 'Asia/Tokyo');
        $japan = $date->subDay()->next("{$slot[1]}day")->setTime((int) $slot[2], (int) $slot[3]);

        return [
            'kyiv' => $japan->setTimezone('Europe/Kyiv')->translatedFormat('l, H:i'),
            'japan' => $japan->translatedFormat('l, H:i'),
        ];
    }

    /**
     * Get all characters associated with this anime.
     *
     * @return BelongsToMany<Character, $this>
     */
    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'anime_character')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get comments for this anime.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * Get the AI descriptions written for this anime.
     *
     * @return HasMany<AnimeDescription, $this>
     */
    public function descriptions(): HasMany
    {
        return $this->hasMany(AnimeDescription::class);
    }

    /**
     * Titles for lists: the Ukrainian one and the main one below it, or only the main one.
     *
     * @return array{0: string, 1: string|null}
     */
    public function displayTitles(): array
    {
        $ukrainian = $this->ukrainianTitle();

        return $ukrainian === null || $ukrainian === $this->title ? [$this->title, null] : [$ukrainian, $this->title];
    }

    /**
     * Get all episodes for this anime.
     *
     * @return HasMany<Episode, $this>
     */
    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class)->orderBy('number');
    }

    /**
     * Get the IDs of this anime on other sites.
     *
     * @return HasMany<AnimeExternalId, $this>
     */
    public function externalIds(): HasMany
    {
        return $this->hasMany(AnimeExternalId::class);
    }

    /**
     * Get all external links for this anime.
     *
     * @return HasMany<AnimeExternalLink, $this>
     */
    public function externalLinks(): HasMany
    {
        return $this->hasMany(AnimeExternalLink::class);
    }

    /**
     * Get all genres associated with this anime.
     *
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'anime_genre')
            ->withTimestamps();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['*'])
            ->logOnlyDirty();
    }

    /**
     * AniDB ID for importing titles, or null when another anime has the same one: its titles could belong to that anime.
     */
    public function importableAniDbId(): ?int
    {
        $id = $this->mainExternalId(AnimeExternalSiteEnum::AniDb);

        return $id === null || $id->isShared() ? null : (int) $id->external_id;
    }

    /**
     * Get all licensors for this anime.
     *
     * @return BelongsToMany<Studio, $this>
     */
    public function licensors(): BelongsToMany
    {
        return $this->belongsToMany(Studio::class, 'anime_licensor')
            ->withPivot('region')
            ->withTimestamps();
    }

    /**
     * Get main characters for this anime.
     *
     * @return BelongsToMany<Character, $this>
     */
    public function mainCharacters(): BelongsToMany
    {
        return $this->characters()->wherePivot('role', CharacterRoleEnum::Main);
    }

    /**
     * The most trusted ID on a site: entered by hand, then from MAL, then from the catalog file.
     */
    public function mainExternalId(AnimeExternalSiteEnum $site): ?AnimeExternalId
    {
        return $this->loadMissing('externalIds')->externalIds
            ->where('site', $site)
            ->sortBy([['source.value', 'asc'], ['id', 'asc']])
            ->first();
    }

    /**
     * Get main studio for this anime.
     *
     * @return Studio|null
     */
    public function mainStudio(): ?Studio
    {
        /** @var Studio|null */
        return $this->studios()->wherePivot('is_main', true)->first();
    }

    /**
     * Mark this anime as successfully synced.
     */
    public function markAsSynced(): void
    {
        self::withoutTimestamps(fn () => $this->update(['last_synced_at' => now(), 'failed_sync_count' => 0]));
    }

    /**
     * Increment the failed sync counter.
     */
    public function markSyncFailed(): void
    {
        self::withoutTimestamps(fn () => $this->increment('failed_sync_count'));
    }

    public function newEloquentBuilder($query): AnimeBuilder
    {
        return new AnimeBuilder($query);
    }

    /**
     * Get all people associated with this anime (directors, etc).
     *
     * @return BelongsToMany<Person, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'anime_person')
            ->withPivot('id', 'role', 'is_manual')
            ->withTimestamps();
    }

    /**
     * Get the season in which this anime premiered (at most one).
     *
     * @return BelongsToMany<Season, $this>
     */
    public function premiereSeasons(): BelongsToMany
    {
        return $this->seasons()->wherePivot('is_premiere', true);
    }

    /**
     * Get prequels for this anime.
     *
     * @return BelongsToMany<Anime, $this>
     */
    public function prequels(): BelongsToMany
    {
        return $this->relatedAnime()->wherePivot('relation_type', AnimeRelationEnum::PREQUEL);
    }

    /**
     * Get all producers for this anime.
     *
     * @return BelongsToMany<Studio, $this>
     */
    public function producers(): BelongsToMany
    {
        return $this->belongsToMany(Studio::class, 'anime_producer')
            ->withPivot('role', 'is_main', 'order', 'notes')
            ->withTimestamps();
    }

    /**
     * Get all promotional videos for this anime.
     *
     * @return HasMany<PromotionVideo, $this>
     */
    public function promotionVideos(): HasMany
    {
        return $this->hasMany(PromotionVideo::class);
    }

    /**
     * Register media collections.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('main_poster')
            ->singleFile();

        $this->addMediaCollection('posters');

        $this->addMediaCollection('screenshots');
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

        $this->addMediaConversion('large')
            ->width(450)
            ->height(700)
            ->sharpen(10)
            ->nonQueued(); // @phpstan-ignore method.notFound
    }

    /**
     * Get all related anime.
     *
     * @return BelongsToMany<Anime, $this>
     */
    public function relatedAnime(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'related_anime', 'anime_id', 'related_anime_id')
            ->withPivot('relation_type')
            ->withTimestamps();
    }

    /**
     * Get reviews for this anime.
     *
     * @return MorphMany<Review, $this>
     */
    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    /**
     * Get the seasons for this anime.
     *
     * @return BelongsToMany<Season, $this>
     */
    public function seasons(): BelongsToMany
    {
        return $this->belongsToMany(Season::class, 'anime_season')
            ->withPivot('part', 'is_premiere')
            ->withTimestamps();
    }

    /**
     * Get sequels for this anime.
     *
     * @return BelongsToMany<Anime, $this>
     */
    public function sequels(): BelongsToMany
    {
        return $this->relatedAnime()->wherePivot('relation_type', AnimeRelationEnum::SEQUEL);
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
                'source' => 'title',
                'onUpdate' => false,
                // The address of a deleted anime is still taken in the database.
                'includeTrashed' => true,
                // A title such as "∞" has nothing for an address.
                'method' => static fn (string $title, string $separator): string => new Slugify()->slugify($title, $separator) ?: 'anime',
            ]
        ];
    }

    /**
     * Get all studios for this anime.
     *
     * @return BelongsToMany<Studio, $this>
     */
    public function studios(): BelongsToMany
    {
        return $this->belongsToMany(Studio::class, 'anime_studio')
            ->withPivot('role', 'is_main', 'order', 'notes')
            ->withTimestamps();
    }

    /**
     * Get supporting characters for this anime.
     *
     * @return BelongsToMany<Character, $this>
     */
    public function supportingCharacters(): BelongsToMany
    {
        return $this->characters()->wherePivot('role', CharacterRoleEnum::Supporting);
    }

    /**
     * Get the AI description the Ukrainian synopsis was made from.
     *
     * @return BelongsTo<AnimeDescription, $this>
     */
    public function synopsisDescription(): BelongsTo
    {
        return $this->belongsTo(AnimeDescription::class, 'synopsis_uk_description_id');
    }

    /**
     * Get all themes associated with this anime.
     *
     * @return BelongsToMany<Theme, $this>
     */
    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(Theme::class, 'anime_theme')
            ->withTimestamps();
    }

    /**
     * Get all titles for this anime.
     *
     * @return HasMany<AnimeTitle, $this>
     */
    public function titles(): HasMany
    {
        return $this->hasMany(AnimeTitle::class);
    }

    /**
     * The Ukrainian title to show: the one a person chose, otherwise by type and then the oldest.
     */
    public function ukrainianTitle(): ?string
    {
        return $this->ukrainianTitles
            ->reject(static fn (AnimeTitle $title): bool => blank($title->title))
            ->sortBy(static fn (AnimeTitle $title): array => [! $title->is_primary, $title->source->priority(), $title->id])
            ->first()?->title;
    }

    /**
     * @return HasMany<AnimeTitle, $this>
     */
    public function ukrainianTitles(): HasMany
    {
        return $this->titles()->where('language', 'uk');
    }

    /**
     * Get all users who have this anime in their list.
     *
     * @return HasMany<UserAnimeList, $this>
     */
    public function userLists(): HasMany
    {
        return $this->hasMany(UserAnimeList::class);
    }

    /**
     * A text that replaces a cleared one is no longer made by AI.
     */
    protected static function booted(): void
    {
        static::saving(static function (self $anime): void {
            if ($anime->exists && $anime->isDirty('synopsis_uk') && blank($anime->synopsis_uk)) {
                $anime->synopsis_uk_description_id = null;
            }
        });
    }

    /**
     * Get the poster URL, preferring media library over image_url.
     *
     * @return Attribute<string|null, never>
     */
    protected function posterUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->getFirstMediaUrl('main_poster') ?: $this->source_image_url);
    }
}
