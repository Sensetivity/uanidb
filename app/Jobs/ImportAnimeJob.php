<?php

namespace App\Jobs;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportQueueEnum;
use App\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Services\AnimeImport\Actions\DispatchAnimeImport;
use App\Services\AnimeImport\Actions\DispatchImportDetails;
use App\Services\AnimeImport\AnimeImportService;
use App\Services\AnimeImport\BaseImportReservation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ImportAnimeJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $backoff = 30;
    public int $timeout = 120;
    public int $tries = 3;

    public function __construct(
        private readonly int $malId,
        private readonly bool $forceUpdate = false,
        private readonly bool $translate = false,
        ?BaseImportReservation $reservation = null,
    ) {
        $this->onQueue(ImportQueueEnum::Imports->queue());
        $this->baseReservation = $reservation;
    }

    public function dispatchTracked(int $malId, ?int $animeId = null): void
    {
        app(DispatchAnimeImport::class)->handle($this->malId, $this->forceUpdate, $this->translate);
    }

    public function handle(AnimeImportService $importService): void
    {
        $existing = Anime::query()->where('mal_id', $this->malId)->first();

        $this->runWithImportLog($existing, function (ImportLog $importLog) use ($importService): void {
            Log::info("ImportAnimeJob: Starting import for MAL ID {$this->malId}.");

            $anime = $importService->importBaseAnimeByMalId($this->malId, $this->forceUpdate);

            if (! $anime) {
                Log::warning("ImportAnimeJob: Anime MAL ID {$this->malId} not found on API.");
                $importLog->markAsFailed("Аніме з MAL ID {$this->malId} не знайдено на MyAnimeList.");

                return;
            }

            $importLog->update(['anime_id' => $anime->id]);

            (new DispatchImportDetails($importLog))->handle($anime, $this->translate);
        }, $this->malId);
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportAnime;
    }
}
