<?php

namespace App\Domain\AnimeImport\Jobs;

use App\Domain\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Domain\AnimeImport\Actions\DispatchImportDetailsAction;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\BaseImportReservation;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportAnimeJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog {
        beginAttempt as private beginUnreservedAttempt;
        failAttempt as private failUnreservedAttempt;
        failed as private failUnreserved;
    }

    public int $backoff = 30;
    public int $timeout = 120;
    public int $tries = 3;

    /** Jobs run without the dispatcher have no reservation. */
    private ?BaseImportReservation $baseReservation = null;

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
        app(DispatchAnimeImportAction::class)->handle($this->malId, $this->forceUpdate, $this->translate);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->baseReservation) {
            $this->baseReservation->cancel($this->failureMessage($exception));
        } else {
            $this->failUnreserved($exception);
        }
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

            (new DispatchImportDetailsAction($importLog))->handle($anime, $this->translate);
        }, $this->malId);
    }

    protected function beginAttempt(?Anime $anime, ?int $malId): ?ImportLog
    {
        return $this->baseReservation
            ? $this->baseReservation->start($this->job)
            : $this->beginUnreservedAttempt($anime, $malId);
    }

    protected function failAttempt(ImportLog $importLog, string $error): void
    {
        if ($this->baseReservation) {
            $this->baseReservation->failAttempt($importLog, $error, $this->job, $this->tries);
        } else {
            $this->failUnreservedAttempt($importLog, $error);
        }
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::ImportAnime;
    }
}
