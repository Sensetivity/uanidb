<?php

namespace App\Console\Commands\Imports;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\AnimeImport\Actions\CompleteAnimeFromMalAction;
use App\Domain\AnimeImport\Enums\CompletionResultEnum;
use App\Domain\AnimeImport\Queries\CompletionQueue;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Illuminate\Console\Command;

class CompleteCatalogCommand extends Command
{
    use DisablesMemoryHogs;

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
        {--dry-run : Show the queue without requests to MAL}';

    private bool $shouldStop = false;

    /**
     * Execute the console command.
     */
    public function handle(CompletionQueue $queue, CompleteAnimeFromMalAction $complete): int
    {
        $limit = (string) $this->option('limit');
        if (! ctype_digit($limit) || (int) $limit < 1) {
            $this->error('--limit must be a positive integer.');

            return self::INVALID;
        }

        $this->info("Waiting for MAL data: {$queue->query()->count()}");

        if ($this->option('dry-run')) {
            foreach ($queue->query()->limit(self::PREVIEW)->pluck('title', 'mal_id') as $malId => $title) {
                $this->line("{$malId}  {$title}");
            }

            return self::SUCCESS;
        }

        $this->disableMemoryHogs();
        $this->trap(static fn (): array => [SIGINT, SIGTERM], function (): void {
            $this->shouldStop = true;
            $this->warn('Stopping after the current anime...');
        });

        $isOutage = $this->fill($queue->query()->limit((int) $limit), $complete);
        $this->line("Left: {$queue->query()->count()}");

        if ($isOutage) {
            $this->error('Stopped after ' . self::MAX_FAILURES_IN_A_ROW . ' failures in a row. The next run will continue.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return bool Whether MAL stopped answering
     */
    private function fill(AnimeBuilder $waiting, CompleteAnimeFromMalAction $complete): bool
    {
        $counts = $failedInARow = [];

        foreach ($waiting->pluck('id') as $id) {
            // Someone may have imported or deleted it since the queue was built.
            $anime = Anime::query()->awaitingMal()->whereKey($id)->first();
            if (! $anime) {
                continue;
            }

            $result = $complete->handle($anime)->value;
            $counts[$result] = ($counts[$result] ?? 0) + 1;
            $this->line("{$anime->mal_id}  {$anime->title}: {$result}");

            $failedInARow = $result === CompletionResultEnum::Failed->value ? [...$failedInARow, $id] : [];
            if ($this->shouldStop || count($failedInARow) === self::MAX_FAILURES_IN_A_ROW) {
                break;
            }
        }

        foreach ($counts as $result => $count) {
            $this->line("{$result}: {$count}");
        }

        if (count($failedInARow) < self::MAX_FAILURES_IN_A_ROW) {
            return false;
        }

        // MAL is down, the anime are not to blame: otherwise three outages would remove them from the queue.
        Anime::withoutTimestamps(static fn () => Anime::query()->whereIn('id', $failedInARow)
            ->where('failed_sync_count', '>', 0)
            ->decrement('failed_sync_count'));

        return true;
    }
}
