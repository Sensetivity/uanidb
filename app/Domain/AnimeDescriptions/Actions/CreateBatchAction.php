<?php

namespace App\Domain\AnimeDescriptions\Actions;

use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Domain\AnimeDescriptions\Franchise\FranchiseFinder;
use App\Domain\AnimeDescriptions\Sources\AnimeSourceReader;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CreateBatchAction
{
    public const MAX_SIZE = 10;

    public function __construct(
        private readonly AnimeSourceReader $reader,
        private readonly FranchiseFinder $franchise,
    ) {}

    /**
     * @param list<int> $animeIds
     */
    public function handle(User $user, array $animeIds): AnimeDescriptionBatch
    {
        $animeIds = array_values(array_unique($animeIds));

        if ($animeIds === [] || count($animeIds) > self::MAX_SIZE) {
            throw new DescriptionException('Оберіть від 1 до ' . self::MAX_SIZE . ' аніме.');
        }

        return DB::transaction(function () use ($user, $animeIds): AnimeDescriptionBatch {
            // The lock makes a second batch with the same anime wait and then see the first one.
            $anime = Anime::query()->whereKey($animeIds)->orderBy('id')->lockForUpdate()->get();

            if ($anime->count() !== count($animeIds)) {
                throw new DescriptionException('Деяких обраних аніме вже немає в базі. Оновіть сторінку й оберіть ще раз.');
            }

            $this->rejectBusy($anime);
            $sources = $this->readSources($anime);

            $batch = AnimeDescriptionBatch::query()->create(['user_id' => $user->id]);
            $batch->descriptions()->createMany($anime->map(static fn (Anime $item): array => [
                'anime_id' => $item->id,
                'status' => DescriptionStatusEnum::Queued,
                'sources' => array_map(static fn (SourceText $source): array => $source->toArray(), $sources[$item->id]),
            ])->all());

            return $batch;
        });
    }

    /**
     * @param Collection<int, Anime> $anime
     *
     * @return array<int, list<SourceText>>
     */
    private function readSources(Collection $anime): array
    {
        $sources = [];

        foreach ($anime as $item) {
            $sources[$item->id] = $this->withoutRepeated($item, $this->reader->read($item));
        }

        $empty = $anime->filter(static fn (Anime $item): bool => $sources[$item->id] === []);

        if ($empty->isNotEmpty()) {
            throw new DescriptionException('Немає джерел із сюжетом: ' . $empty->implode('title', ', ') . '.');
        }

        return $sources;
    }

    /**
     * @param Collection<int, Anime> $anime
     */
    private function rejectBusy(Collection $anime): void
    {
        $busy = AnimeDescription::query()->unfinished()->whereIn('anime_id', $anime->modelKeys())->pluck('anime_id');

        if ($busy->isNotEmpty()) {
            throw new DescriptionException('Уже є в незавершеній партії: ' . $anime->whereIn('id', $busy)->implode('title', ', ') . '.');
        }
    }

    /**
     * A text that an earlier part also has says nothing new about a sequel. It stays only when there is no other.
     *
     * @param list<SourceText> $sources
     *
     * @return list<SourceText>
     */
    private function withoutRepeated(Anime $anime, array $sources): array
    {
        $known = [];

        foreach ($this->franchise->previousParts($anime) as $part) {
            $known = [...$known, ...array_map(static fn (SourceText $source): string => trim($source->text), $this->reader->read($part))];
        }

        $own = array_values(array_filter($sources, static fn (SourceText $source): bool => ! in_array(trim($source->text), $known, true)));

        return $own === [] ? $sources : $own;
    }
}
