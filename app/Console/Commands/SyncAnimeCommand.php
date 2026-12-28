<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Services\AnimeImport\ImportRunContext;
use App\Services\Sync\DataSyncScheduler;
use Illuminate\Console\Command;

class SyncAnimeCommand extends Command
{
    protected $description = 'Sync anime data based on priority scores';
    protected $signature = 'anime:sync {--batch=10 : Number of anime to sync per run} {--recalculate : Only recalculate priorities, do not dispatch jobs} {--dry-run : Preview without saving priorities or dispatching jobs}';

    public function handle(DataSyncScheduler $scheduler): int
    {
        $batchSize = (int) $this->option('batch');

        $dryRun = (bool) $this->option('dry-run');
        $recalculateOnly = (bool) $this->option('recalculate');

        if ($dryRun && !$recalculateOnly) {
            $this->info('Preview uses stored priorities. Recalculating may change the selection.');
        } else {
            $this->info('Recalculating sync priorities...');
            $count = $scheduler->recalculateAllPriorities(persist: !$dryRun);
            $this->info($dryRun
                ? "Calculated priorities for {$count} anime without saving."
                : "Recalculated priorities for {$count} anime.");
        }

        if ($recalculateOnly) {
            return self::SUCCESS;
        }

        $batch = $scheduler->getNextBatch($batchSize);

        if ($batch->isEmpty()) {
            $this->info('No anime need syncing at this time.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Would sync {$batch->count()} anime:");

            foreach ($batch as $anime) {
                $jobs = $scheduler->determineSyncJobs($anime);
                $jobNames = array_map(fn (string $class): string => class_basename($class), $jobs);
                $this->line("  [{$anime->sync_priority}] {$anime->title} (MAL: {$anime->mal_id}) → " . implode(', ', $jobNames));
            }

            return self::SUCCESS;
        }

        $dispatched = 0;
        ImportRunContext::forCommand((string) $this->getName(), static function () use ($batch, $scheduler, &$dispatched): void {
            $dispatched = $batch->filter(fn (Anime $anime): bool => $scheduler->dispatchSyncForAnime($anime))->count();
        });
        $skipped = $batch->count() - $dispatched;
        $this->info("Dispatched sync jobs for {$dispatched} anime. Skipped {$skipped}.");

        return self::SUCCESS;
    }
}
