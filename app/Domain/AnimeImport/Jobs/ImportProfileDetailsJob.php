<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Middleware\JikanRateLimitMiddleware;
use App\Domain\AnimeImport\ProfileDetailsImporter;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportProfileDetailsJob implements ShouldQueue
{
    use Queueable;

    public int $backoff = 30;
    public bool $deleteWhenMissingModels = true;
    public int $maxExceptions = 3;
    public int $tries = 5;

    public function __construct(public readonly Character|Person|Episode|Studio $record)
    {
        $this->onQueue(ImportQueueEnum::Imports->queue());
    }

    public function handle(ProfileDetailsImporter $importer): void
    {
        $importer->import($this->record);
    }

    /** @return list<JikanRateLimitMiddleware> */
    public function middleware(): array
    {
        return [new JikanRateLimitMiddleware()];
    }
}
