<?php

namespace App\Models;

use App\Domain\Help\Enums\HelpCategoryEnum;
use Cviebrock\EloquentSluggable\Sluggable;
use Database\Factories\HelpArticleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property HelpCategoryEnum $category
 * @property string $body Markdown
 * @property int $sort_order
 * @property bool $is_published
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 */
class HelpArticle extends BaseModel
{
    /** @use HasFactory<HelpArticleFactory> */
    use HasFactory;

    use LogsActivity;
    use Sluggable;
    use SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_published' => true,
        'sort_order' => 0,
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'category' => HelpCategoryEnum::class,
        'is_published' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['*'])
            ->logExcept(['sort_order', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Return the sluggable configuration array for this model.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sluggable(): array
    {
        return ['slug' => ['source' => 'title', 'onUpdate' => false]];
    }
}
