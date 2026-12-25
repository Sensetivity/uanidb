<?php

namespace App\Console\Commands\Imports;

use App\Services\ProfileDetails\ProfileDetailsImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;

class ImportDetails extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import missing character, people and episode details from MAL';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:details {--limit=100 : Maximum profiles to import per run}';

    /**
     * Execute the console command.
     */
    public function handle(ProfileDetailsImporter $importer): int
    {
        $limit = (string) $this->option('limit');
        if (! ctype_digit($limit) || (int) $limit < 1) {
            $this->error('--limit must be a positive integer.');

            return self::INVALID;
        }

        $this->disableMemoryHogs();

        $result = $importer->importBatch((int) $limit);
        $this->info("Processed {$result['processed']} profile(s), {$result['failed']} failed.");

        if ($result['stopped']) {
            $this->error('Stopped after repeated MAL failures. The next run will continue.');

            return self::FAILURE;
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
