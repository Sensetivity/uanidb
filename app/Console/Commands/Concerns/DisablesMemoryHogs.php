<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;

trait DisablesMemoryHogs
{
    /**
     * Telescope and the logs keep every request and query in memory during long runs.
     * Combining all collected records needs more than the default limit.
     */
    private function disableMemoryHogs(): void
    {
        ini_set('memory_limit', '1G');
        DB::disableQueryLog();

        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        activity()->disableLogging();
    }
}
