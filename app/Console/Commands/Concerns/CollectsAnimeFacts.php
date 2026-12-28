<?php

namespace App\Console\Commands\Concerns;

use App\Models\Anime;

/**
 * Options and output shared by commands that collect facts about the anime in the database.
 */
trait CollectsAnimeFacts
{
    /**
     * @return array<int, string> Titles by MAL ID
     */
    private function animeTitles(): array
    {
        return Anime::query()->whereNotNull('mal_id')->orderBy('mal_id')->pluck('title', 'mal_id')->all();
    }

    /**
     * @return list<int>|null Null when an option is not a MAL ID
     */
    private function malIds(): ?array
    {
        $ids = array_values(array_filter($this->option('id'), is_string(...)));

        return array_all($ids, static fn (string $id): bool => ctype_digit($id)) ? array_map(intval(...), $ids) : null;
    }

    private function reject(string $message): int
    {
        $this->error($message);

        return self::INVALID;
    }

    /**
     * @param array{saved: int, downloaded: int, errors: list<string>, stopped: string|null} $result
     */
    private function showFacts(string $source, string $unit, string $directory, array $result): int
    {
        $this->info("{$source}: {$result['saved']} anime saved, {$result['downloaded']} {$unit} downloaded, " . count($result['errors']) . " failed. See storage/app/uk-data/{$directory}");

        foreach ($result['errors'] as $error) {
            $this->warn("  {$error}");
        }

        if ($result['stopped'] !== null) {
            $this->error("  {$result['stopped']}. The next run will continue.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
