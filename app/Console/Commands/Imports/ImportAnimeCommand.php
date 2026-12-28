<?php

namespace App\Console\Commands\Imports;

use App\Domain\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\ImportRunContext;
use App\Domain\Localization\Jobs\TranslateAnimeJob;
use Illuminate\Console\Command;

class ImportAnimeCommand extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import a single anime by MAL ID';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:anime
        {malId : MyAnimeList ID}
        {--force : Force update even if anime exists}
        {--queue : Dispatch import as a queued job}
        {--translate : Translate to Ukrainian after import}';

    /**
     * Execute the console command.
     */
    public function handle(AnimeImportService $importService, DispatchAnimeImportAction $dispatch): int
    {
        $malId = (int) $this->argument('malId');
        $force = $this->option('force');
        $translate = $this->option('translate');

        if ($this->option('queue')) {
            $queued = ImportRunContext::forCommand(
                (string) $this->getName(),
                static fn (): bool => $dispatch->handle($malId, $force, $translate),
            );
            if ($queued) {
                $this->info("Dispatched import job for MAL ID: {$malId}");
            } else {
                $this->warn("Skipped MAL ID {$malId}. A base import is already queued or running.");
            }

            return self::SUCCESS;
        }

        $this->info("Importing anime with MAL ID: {$malId}...");

        try {
            $anime = $importService->importAnimeByMalId($malId, $force);

            if ($anime) {
                $this->info("Successfully imported: {$anime->title} (ID: {$anime->id})");

                if ($translate) {
                    TranslateAnimeJob::dispatch($anime->id);
                    $this->info('Dispatched translation job.');
                }
            } else {
                $this->warn("Anime with MAL ID {$malId} not found.");
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Import failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
