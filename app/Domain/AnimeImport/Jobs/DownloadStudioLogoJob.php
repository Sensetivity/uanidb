<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Models\Studio;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DownloadStudioLogoJob implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;
    public int $tries = 3;

    public function __construct(public readonly Studio $studio)
    {
        $this->onQueue(ImportQueueEnum::Media->queue());
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(): void
    {
        if (! $this->studio->source_logo_url || $this->studio->hasMedia('logo')) {
            return;
        }

        $this->studio->addMediaFromUrl($this->studio->source_logo_url)->toMediaCollection('logo');
    }
}
