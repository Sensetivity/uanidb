<?php

namespace App\Console\Commands\Imports;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Jobs\ImportCharactersStaffJob;
use App\Models\Anime;
use Illuminate\Console\Command;

class ImportCharactersCommand extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import or reimport characters and staff for an existing anime';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:characters
        {malId : MAL ID of the anime}
        {--queue : Dispatch as queued job}';

    /**
     * Execute the console command.
     */
    public function handle(AnimeImportService $importService): int
    {
        $malId = (int) $this->argument('malId');

        $anime = Anime::query()->where('mal_id', $malId)->first();

        if (!$anime) {
            $this->error("Anime with MAL ID {$malId} not found in database.");

            return self::FAILURE;
        }

        if ($this->option('queue')) {
            ImportCharactersStaffJob::dispatch($anime->id);
            $this->info("Dispatched characters/staff import job for: {$anime->title}");

            return self::SUCCESS;
        }

        $this->info("Importing characters and staff for: {$anime->title}...");

        try {
            $importService->importCharactersAndStaff($anime);
            $this->info("Successfully imported characters and staff for: {$anime->title}");

            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Import failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
