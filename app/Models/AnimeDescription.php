<?php

namespace App\Models;

use App\Domain\AnimeDescriptions\Enums\DescriptionSourceEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStageEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use Carbon\Carbon;
use Database\Factories\AnimeDescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A Ukrainian description of one anime, written by AI and checked by a person.
 *
 * @property int $id
 * @property int $batch_id
 * @property int $anime_id
 * @property DescriptionStatusEnum $status
 * @property DescriptionStageEnum|null $stage what the agent is doing now
 * @property list<array<string, mixed>> $sources texts as they were when the batch was created
 * @property list<array{text: string, part?: string, sources: list<int>}>|null $facts source numbers start from 1; see FactPartEnum for the part
 * @property list<array{use: string, who: string, variants: list<string>}>|null $names
 * @property list<string>|null $conflicts
 * @property string|null $text current text with the person's edits
 * @property string|null $generated_text last text of the agent, before small fixes
 * @property list<array<string, mixed>>|null $problems
 * @property string|null $remark why the person returned the text
 * @property int $rounds how many times the person returned the text
 * @property string|null $failure_reason
 * @property string|null $replaced_text description that was on the site before
 * @property int|null $reviewed_by
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Anime $anime
 * @property-read AnimeDescriptionBatch $batch
 * @property-read User|null $reviewer
 */
class AnimeDescription extends Model
{
    /** @use HasFactory<AnimeDescriptionFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'rounds' => 0,
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => DescriptionStatusEnum::class,
        'stage' => DescriptionStageEnum::class,
        'sources' => 'array',
        'facts' => 'array',
        'names' => 'array',
        'conflicts' => 'array',
        'problems' => 'array',
        'rounds' => 'integer',
        'published_at' => 'datetime',
    ];

    /** @var array<string> */
    protected $guarded = ['id'];

    /**
     * Deleted anime are included, so that a batch never loses its rows.
     *
     * @return BelongsTo<Anime, $this>
     */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class)->withTrashed();
    }

    /**
     * @return BelongsTo<AnimeDescriptionBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(AnimeDescriptionBatch::class, 'batch_id');
    }

    /**
     * Sources that must be named on the site: Wikipedia and Anime News Network, if a fact is based on them.
     *
     * @return list<array{name: string, url: string}>
     */
    public function publicCredits(): array
    {
        $used = array_unique(array_merge(...array_column($this->facts ?? [], 'sources')));
        $credits = [];

        foreach ($this->sources as $index => $source) {
            $isPublic = in_array(DescriptionSourceEnum::from($source['kind']), [DescriptionSourceEnum::Ann, DescriptionSourceEnum::Wikipedia], true);

            if ($isPublic && in_array($index + 1, $used, true) && Str::isUrl($source['url'] ?? '', ['http', 'https'])) {
                $credits[$source['url']] = ['name' => $source['label'], 'url' => $source['url']];
            }
        }

        return array_values($credits);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Changes together with anything the person decides on: the text, its problems and names.
     */
    public function version(): string
    {
        return hash('sha256', (string) json_encode([$this->text, $this->problems, $this->names]));
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function unfinished(Builder $query): void
    {
        $query->whereNotIn('status', DescriptionStatusEnum::final());
    }
}
