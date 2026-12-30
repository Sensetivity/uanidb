<?php

namespace App\Domain\UkrainianData;

use App\Domain\UkrainianData\Dto\AnimeEntry;
use App\Domain\UkrainianData\Dto\RawPage;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Reads and writes the JSON files in storage/app/uk-data.
 */
class RecordStore
{
    private const string ROOT = 'uk-data';

    /**
     * @return array<string, mixed>|null
     */
    public function animeByMalId(int $malId): ?array
    {
        return $this->read($this->path('anime', "mal-{$malId}"));
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    public function ann(): iterable
    {
        yield from $this->readAll('ann');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function annByMalId(int $malId): ?array
    {
        return $this->read($this->path('ann', "mal-{$malId}"));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function overrides(): array
    {
        $overrides = [];

        foreach ($this->files('overrides') as $path) {
            $overrides[basename($path, '.json')] = $this->read($path) ?? [];
        }

        return $overrides;
    }

    public function page(string $id): ?RawPage
    {
        $data = $this->read($this->path('pages', $id));

        return $data === null ? null : RawPage::fromArray($data);
    }

    /**
     * @return iterable<RawPage>
     */
    public function pages(): iterable
    {
        foreach ($this->readAll('pages') as $data) {
            yield RawPage::fromArray($data);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function putAnn(int $malId, array $data): void
    {
        $this->write($this->path('ann', "mal-{$malId}"), $data);
    }

    public function putPage(RawPage $page): void
    {
        $this->write($this->path('pages', $page->id), $page->toArray());
    }

    public function putRecord(SourceRecord $record): void
    {
        $this->write($this->path('records', $record->id), $record->toArray());
    }

    /**
     * @param array<string, mixed> $report
     */
    public function putReport(array $report): void
    {
        $this->write(self::ROOT . '/report.json', $report);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function putWiki(int $malId, array $data): void
    {
        $this->write($this->path('wiki', "mal-{$malId}"), $data);
    }

    public function record(string $id): ?SourceRecord
    {
        $data = $this->read($this->path('records', $id));

        return $data === null ? null : SourceRecord::fromArray($data);
    }

    /**
     * @return iterable<SourceRecord>
     */
    public function records(?UkDataSourceEnum $source = null): iterable
    {
        foreach ($this->readAll('records', $source === null ? '' : "{$source->value}-") as $data) {
            yield SourceRecord::fromArray($data);
        }
    }

    /**
     * Write the entries and remove files of entries that no longer exist.
     *
     * @param iterable<AnimeEntry> $entries
     */
    public function replaceAnime(iterable $entries): void
    {
        $written = [];

        foreach ($entries as $entry) {
            $path = $this->path('anime', $entry->key);
            $this->write($path, $entry->toArray());
            $written[] = $path;
        }

        $this->disk()->delete(array_values(array_diff($this->files('anime'), $written)));
    }

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return $this->read(self::ROOT . '/report.json') ?? [];
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    public function wiki(): iterable
    {
        yield from $this->readAll('wiki');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function wikiByMalId(int $malId): ?array
    {
        return $this->read($this->path('wiki', "mal-{$malId}"));
    }

    /**
     * Links to Wikipedia added by hand. A part is the title of a film or an episode that has its own summary in the article.
     * The first episode is needed when an article about a season is shared by several anime.
     *
     * @return array<int, list<array{language: string, relation: string, url: string, part?: string, first_episode?: int}>> Links by MAL ID
     */
    public function wikiLinks(): array
    {
        $links = [];

        foreach ($this->files('wiki-links', 'mal-') as $path) {
            foreach ($this->read($path)['articles'] ?? [] as $article) {
                if (! isset($article['language'], $article['relation'], $article['url'])) {
                    throw new RuntimeException("Invalid link in {$path}: language, relation and url are required");
                }

                $links[(int) substr(basename($path, '.json'), 4)][] = $article;
            }
        }

        return $links;
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk('local');
    }

    /**
     * Storage::files() misses files on some Docker mounts, because PHP directory iterators do. scandir() does not.
     *
     * @return list<string>
     */
    private function files(string $directory, string $prefix = ''): array
    {
        $path = self::ROOT . "/{$directory}";
        $names = is_dir($this->disk()->path($path)) ? (scandir($this->disk()->path($path)) ?: []) : [];
        $names = array_filter($names, static fn (string $name): bool => str_starts_with($name, $prefix) && str_ends_with($name, '.json'));
        sort($names, SORT_NATURAL);

        return array_map(static fn (string $name): string => "{$path}/{$name}", $names);
    }

    private function path(string $directory, string $id): string
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9_]+)+$/i', $id)) {
            throw new InvalidArgumentException("Invalid record identifier: {$id}");
        }

        return self::ROOT . "/{$directory}/{$id}.json";
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $path): ?array
    {
        $json = $this->disk()->get($path);

        if ($json === null) {
            return null;
        }

        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Invalid JSON in {$path}: {$exception->getMessage()}", previous: $exception);
        }

        return is_array($data) ? $data : throw new RuntimeException("Invalid JSON in {$path}: an object is expected");
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function readAll(string $directory, string $prefix = ''): iterable
    {
        foreach ($this->files($directory, $prefix) as $path) {
            if (($data = $this->read($path)) !== null) {
                yield $data;
            }
        }
    }

    /**
     * Write through a temporary file, so that an interrupted run never leaves half of a file.
     * Most files do not change between runs, and reading is cheaper than writing.
     *
     * @param array<string, mixed> $data
     */
    private function write(string $path, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";

        if ($this->disk()->get($path) === $json) {
            return;
        }

        $temporary = "{$path}.tmp";

        if (! $this->disk()->put($temporary, $json) || ! $this->disk()->move($temporary, $path)) {
            throw new RuntimeException("Cannot write {$path}");
        }
    }
}
