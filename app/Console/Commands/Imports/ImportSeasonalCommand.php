<?php

namespace App\Console\Commands\Imports;

use App\Services\AnimeImport\AnimeImportService;
use Illuminate\Console\Command;

class ImportSeasonalCommand extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import seasonal anime from MAL';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:seasonal
        {year : Year (e.g. 2024)}
        {season : Season name (winter, spring, summer, fall)}
        {--pages= : Maximum pages to import (all by default)}
        {--force : Force update even if anime exists}';

    /**
     * Execute the console command.
     */
    public function handle(AnimeImportService $importService): int
    {
        $year = (int) $this->argument('year');
        $season = strtolower($this->argument('season'));
        $pages = $this->option('pages');
        if ($pages !== null && (! ctype_digit((string) $pages) || (int) $pages < 1)) {
            $this->error('--pages must be a positive integer.');

            return self::INVALID;
        }
        $pages = $pages === null ? null : (int) $pages;
        $force = $this->option('force');

        $scope = $pages === null ? 'all pages' : "up to {$pages} page(s)";
        $this->info("Importing {$season} {$year} anime ({$scope})...");

        try {
            $imported = 0;
            foreach ($importService->importSeasonalAnime($year, $season, $pages, $force) as $anime) {
                $imported++;
                if ($this->output->isVerbose()) {
                    $this->line("[{$imported}] MAL {$anime->mal_id} · {$anime->title}");
                } elseif ($imported % 25 === 0) {
                    $this->line("Processed {$imported} anime...");
                }
            }

            $this->info("Successfully imported {$imported} anime.");
            $this->line(sprintf('Peak memory: %.1f MiB', memory_get_peak_usage(true) / 1048576), verbosity: 'v');

            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Import failed: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
