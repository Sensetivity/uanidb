<?php

namespace App\Console\Commands\Imports;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\AnimeImport\Actions\CompleteAnimeFromMalAction;
use App\Domain\AnimeImport\Enums\CompletionResultEnum;
use App\Domain\AnimeImport\Queries\CompletionQueue;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Models\Anime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CompleteCatalogCommand extends Command
{
    use DisablesMemoryHogs;

    private const string CATALOG = 'offline-database/anime-offline-database.jsonl';
    private const int MAX_FAILURES_IN_A_ROW = 5;
    private const int PREVIEW = 20;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fill anime that have only basic data from MAL. The next run continues where this one stopped';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:complete
        {--limit=500 : Maximum anime to fill per run}
        {--max-id= : Only anime with an ID up to this one}
        {--dry-run : Show the queue without requests to MAL}';

    private bool $shouldStop = false;

    /**
     * Execute the console command.
     */
    public function handle(CompletionQueue $queue, CompleteAnimeFromMalAction $complete): int
    {
        foreach (['limit', 'max-id'] as $option) {
            $value = $this->option($option);
            if ($value !== null && (! ctype_digit((string) $value) || (int) $value < 1)) {
                $this->error("--{$option} must be a positive integer.");

                return self::INVALID;
            }
        }

        $path = Storage::disk('local')->path(self::CATALOG);
        if (! is_file($path)) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }

        $this->disableMemoryHogs();
        $waiting = $queue->malIds($path, $this->option('max-id') === null ? null : (int) $this->option('max-id'));
        $this->info('Waiting for MAL data: ' . count($waiting));

        if ($this->option('dry-run')) {
            $titles = Anime::query()->whereIn('mal_id', array_slice($waiting, 0, self::PREVIEW))->pluck('title', 'mal_id');
            foreach (array_slice($waiting, 0, self::PREVIEW) as $malId) {
                $this->line("{$malId}  {$titles[$malId]}");
            }

            return self::SUCCESS;
        }

        if ($waiting === []) {
            $this->info('Nothing to complete.');
            $this->listLeftOut();

            return self::SUCCESS;
        }

        return $this->fill($complete, $waiting, (int) $this->option('limit'));
    }

    /** @param list<int> $waiting */
    private function fill(CompleteAnimeFromMalAction $complete, array $waiting, int $limit): int
    {
        $this->trap(static fn (): array => [SIGINT, SIGTERM], function (): void {
            $this->shouldStop = true;
            $this->warn('Stopping after the current anime...');
        });

        $counts = array_fill_keys(array_column(CompletionResultEnum::cases(), 'value'), 0);
        $failedInARow = [];
        $startedAt = microtime(true);

        foreach (array_slice($waiting, 0, $limit) as $malId) {
            $anime = Anime::query()->where('mal_id', $malId)->first();
            // Someone may have imported or deleted it since the queue was built.
            if (! $anime || $anime->last_synced_at !== null) {
                continue;
            }

            $result = $complete->handle($anime);
            $counts[$result->value]++;
            $this->line("{$malId}  {$anime->title}: {$result->value}");

            $failedInARow = $result === CompletionResultEnum::Failed ? [...$failedInARow, $malId] : [];
            if ($this->shouldStop || count($failedInARow) >= self::MAX_FAILURES_IN_A_ROW) {
                break;
            }
        }

        $isOutage = count($failedInARow) >= self::MAX_FAILURES_IN_A_ROW;
        if ($isOutage) {
            // MAL is down, the anime are not to blame: otherwise three outages would remove them from the queue.
            Anime::query()->whereIn('mal_id', $failedInARow)->where('failed_sync_count', '>', 0)->decrement('failed_sync_count');
        }

        $processed = array_sum($counts);
        foreach ($counts as $name => $count) {
            $this->line("{$name}: {$count}");
        }
        $this->line('Left: ' . (count($waiting) - $processed));
        if ($processed > 0) {
            $this->line(sprintf('Average time per anime: %.1f s', (microtime(true) - $startedAt) / $processed));
        }
        $this->listLeftOut();

        if ($isOutage) {
            $this->error('Stopped after ' . self::MAX_FAILURES_IN_A_ROW . ' failures in a row. The next run will continue.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function listLeftOut(): void
    {
        $failed = Anime::query()->awaitingMal()->where('failed_sync_count', '>=', CompletionQueue::MAX_FAILURES)->count();
        if ($failed > 0) {
            $this->warn('Left out after ' . CompletionQueue::MAX_FAILURES . " failures: {$failed}. Import them one by one in the admin panel.");
        }

        $adult = Anime::query()->awaitingMal()->where('rating', AnimeRatingEnum::Rx)->orderBy('id')->pluck('title', 'mal_id');
        if ($adult->isEmpty()) {
            return;
        }

        $this->warn('Rated as hentai by MAL and left without data:');
        foreach ($adult as $malId => $title) {
            $this->line("{$malId}  {$title}");
        }
    }
}
