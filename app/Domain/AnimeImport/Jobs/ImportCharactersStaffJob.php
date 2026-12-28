<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Domain\AnimeImport\Jobs\Middleware\JikanRateLimitMiddleware;
use App\Models\Anime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ImportCharactersStaffJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $maxExceptions = 3;
    public int $timeout = 600;
    public int $tries = 5;

    public function __construct(
        private readonly int $animeId,
    ) {
        $this->onQueue(ImportQueueEnum::Imports->queue());
    }

    /**
     * @return array<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30, 60, 120];
    }

    public function handle(AnimeImportService $importService): void
    {
        $anime = Anime::query()->find($this->animeId);

        $this->runWithImportLog($anime, function ($importLog) use ($importService): void {
            if (! $anime = $this->resolveAnimeOrSkip($this->animeId, $importLog)) {
                return;
            }

            Log::info("ImportCharactersStaffJob: Starting for '{$anime->title}' (ID: {$anime->id}).");
            $importService->importCharactersAndStaff($anime);
            Log::info("ImportCharactersStaffJob: Completed for '{$anime->title}' (ID: {$anime->id}).");
        });
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new JikanRateLimitMiddleware()];
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportCharactersStaff;
    }
}
