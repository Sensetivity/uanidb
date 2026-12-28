<?php

namespace Database\Seeders;

use App\Models\Genre;
use App\Models\Studio;
use App\Models\Theme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class CatalogSeeder extends Seeder
{
    /**
     * Add missing genres, themes and studios. Existing records stay as they are.
     */
    public function run(): void
    {
        $this->addMissing('genres', Genre::query(), 'mal_title');
        $this->addMissing('themes', Theme::query(), 'mal_title');
        $this->addMissing('studios', Studio::query()->withTrashed(), 'mal_id');
    }

    /** @param Builder<covariant \Illuminate\Database\Eloquent\Model> $query */
    private function addMissing(string $file, Builder $query, string $key): void
    {
        $existing = $query->pluck($key)->flip();

        $missing = collect(File::json(database_path("seeders/catalog/{$file}.json"), JSON_THROW_ON_ERROR))
            ->reject(static fn (array $row): bool => $existing->has($row[$key]));

        DB::transaction(static fn () => activity()->withoutLogs(
            static fn () => $missing->each(static fn (array $row) => $query->getModel()->newQuery()->create($row)),
        ));

        $this->command?->info("{$file}: {$missing->count()} added, {$existing->count()} already present.");
    }
}
