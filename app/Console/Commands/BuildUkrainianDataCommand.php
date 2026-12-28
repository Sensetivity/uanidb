<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Services\UkrainianData\UkrainianDataService;
use Illuminate\Console\Command;

class BuildUkrainianDataCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Combine collected Ukrainian anime data into JSON files without contacting the sites';
    protected $signature = 'uk-data:build {--reparse : Parse the saved pages again first}';

    public function handle(UkrainianDataService $service): int
    {
        $this->disableMemoryHogs();
        $this->raiseMemoryLimit();

        $report = $service->build(reparse: (bool) $this->option('reparse'));

        foreach ($report['parse_errors'] as $error) {
            $this->warn("  {$error['id']} {$error['message']}");
        }

        $this->info("Built {$report['anime']} anime file(s) from " . array_sum($report['records']) . ' record(s), ' . count($report['review']) . ' warning(s) to review. See storage/app/uk-data/report.json');

        return self::SUCCESS;
    }
}
