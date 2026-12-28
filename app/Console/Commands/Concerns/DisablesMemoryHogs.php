<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;

trait DisablesMemoryHogs
{
    /**
     * Telescope and the logs keep every request and query in memory during long runs.
     */
    private function disableMemoryHogs(): void
    {
        DB::disableQueryLog();

        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        activity()->disableLogging();
    }

    /**
     * Collected Ukrainian data does not fit into the default limit.
     */
    private function raiseMemoryLimit(): void
    {
        ini_set('memory_limit', '1G');
    }
}
