<?php

namespace App\Console\Commands\Imports;

use App\Services\AnimeImport\Actions\DispatchAnimeImport;
use App\Services\AnimeImport\AnimeImportService;
use App\Services\AnimeImport\ImportRunContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;

class ImportAnimeBatch extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import a batch of anime by MAL ID range';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:anime-batch
        {--from=1 : Starting MAL ID}
        {--to=100 : Ending MAL ID}
        {--force : Force update even if anime exists}
        {--queue : Dispatch imports as queued jobs}';

    /**
     * Execute the console command.
     */
    public function handle(AnimeImportService $importService, DispatchAnimeImport $dispatch): int
    {
        $from = (int) $this->option('from');
        $to = (int) $this->option('to');
        $force = (bool) $this->option('force');

        $this->info("Importing anime from MAL ID {$from} to {$to}...");

        if ($this->option('queue')) {
            $dispatched = 0;
            $skipped = 0;
            ImportRunContext::forCommand((string) $this->getName(), static function () use ($from, $to, $force, $dispatch, &$dispatched, &$skipped): void {
                for ($malId = $from; $malId <= $to; $malId++) {
                    if ($dispatch->handle($malId, $force)) {
                        $dispatched++;
                    } else {
                        $skipped++;
                    }
                }
            });
            $this->info("Dispatched {$dispatched} import jobs. Skipped {$skipped} active imports.");

            return self::SUCCESS;
        }

        $this->disableMemoryHogs();

        $bar = $this->output->createProgressBar($to - $from + 1);
        $bar->start();

        $imported = 0;
        $errors = 0;

        for ($malId = $from; $malId <= $to; $malId++) {
            try {
                $anime = $importService->importAnimeByMalId($malId, $force);
                if ($anime) {
                    $imported++;
                }
            } catch (\Exception $e) {
                $errors++;
                $this->newLine();
                $this->warn("Failed to import MAL ID {$malId}: {$e->getMessage()}");
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Import completed: {$imported} anime imported successfully.");

        if ($errors > 0) {
            $this->warn("{$errors} anime had errors during import.");
        }

        return self::SUCCESS;
    }

    private function disableMemoryHogs(): void
    {
        DB::disableQueryLog();

        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        activity()->disableLogging();
    }
}
