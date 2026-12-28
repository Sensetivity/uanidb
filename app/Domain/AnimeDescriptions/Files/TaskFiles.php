<?php

namespace App\Domain\AnimeDescriptions\Files;

use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Files through which the commands and the agents exchange data.
 * Every start of an anime gets a new numbered folder, so nothing is overwritten.
 */
class TaskFiles
{
    private const string ROOT = 'ai-descriptions';

    public function create(AnimeDescription $description): string
    {
        $directory = $this->directory($description) . '/' . ($this->lastAttempt($description) + 1);

        if (! $this->disk()->makeDirectory($directory)) {
            throw new RuntimeException("Cannot create {$directory}");
        }

        return $directory;
    }

    public function current(AnimeDescription $description): string
    {
        $attempt = $this->lastAttempt($description);

        return $attempt > 0
            ? $this->directory($description) . "/{$attempt}"
            : throw new DescriptionException('Роботу над цим аніме ще не розпочато: виконайте descriptions:start.');
    }

    /**
     * @return array<string, mixed>
     */
    public function read(string $directory, string $file): array
    {
        $json = $this->disk()->get("{$directory}/{$file}");

        if ($json === null) {
            throw new DescriptionException("Немає файлу {$file} у папці {$directory}.");
        }

        // Windows programs may start a file with a byte order mark.
        $data = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $json), true);

        return is_array($data)
            ? $data
            : throw new DescriptionException("Файл {$file} не є обʼєктом JSON. Він має містити лише JSON, без пояснень і без ```.");
    }

    /**
     * Written through a temporary file, so that an interrupted run never leaves half of a file.
     *
     * @param array<string, mixed> $data
     */
    public function write(string $directory, string $file, array $data): void
    {
        $path = "{$directory}/{$file}";
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";

        if (! $this->disk()->put("{$path}.tmp", $json) || ! $this->disk()->move("{$path}.tmp", $path)) {
            throw new RuntimeException("Cannot write {$path}");
        }
    }

    private function directory(AnimeDescription $description): string
    {
        return self::ROOT . "/{$description->batch_id}/mal-{$description->anime->mal_id}";
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk('local');
    }

    /**
     * Uses scandir(), because Storage lists some Docker mounts incompletely.
     */
    private function lastAttempt(AnimeDescription $description): int
    {
        $path = $this->disk()->path($this->directory($description));
        $attempts = array_map(intval(...), array_filter(is_dir($path) ? (scandir($path) ?: []) : [], ctype_digit(...)));

        return $attempts === [] ? 0 : max($attempts);
    }
}
