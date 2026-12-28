<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RefreshSeasonsCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Update the current season and link airing anime to it';
    protected $signature = 'seasons:refresh
                            {--all : Fill premieres and continuing seasons for the whole catalog}
                            {--dry-run : Show what would change without saving it}';

    public function handle(AnimeSeasonLinker $linker): int
    {
        $this->disableMemoryHogs();

        $all = (bool) $this->option('all');

        if ($this->option('dry-run')) {
            DB::beginTransaction();

            try {
                $result = $linker->refresh($all);
            } finally {
                DB::rollBack();
            }

            $this->warn('Dry run: nothing was saved.');
        } else {
            $result = $linker->refresh($all);
        }

        $this->info("Current season: {$result['current']}");
        $this->line("Premieres marked: {$result['premieres']}");
        $this->line("Links added: {$result['links']}");
        $this->line("Seasons created: {$result['seasons']}");

        return self::SUCCESS;
    }
}
