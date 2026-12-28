<?php

namespace App\Domain\AnimeDescriptions\Sources;

use App\Models\Anime;
use App\Models\AnimeSourceCount;
use Illuminate\Support\Facades\DB;

/**
 * Reading the files of the whole catalogue takes many seconds, so the numbers are kept in the database.
 */
class SourceCounter
{
    public function __construct(private readonly AnimeSourceReader $reader) {}

    /**
     * @return int number of anime that have at least one file with a plot
     */
    public function rebuild(): int
    {
        $rows = [];

        foreach (Anime::query()->select(['id', 'mal_id'])->lazyById() as $anime) {
            $counts = $this->reader->countFiles($anime);

            if (array_sum($counts) > 0) {
                $rows[] = ['anime_id' => $anime->id, ...$counts, 'counted_at' => now()];
            }
        }

        DB::transaction(static function () use ($rows): void {
            AnimeSourceCount::query()->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                AnimeSourceCount::query()->insert($chunk);
            }
        });

        return count($rows);
    }
}
