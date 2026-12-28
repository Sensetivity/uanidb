<?php

namespace App\Jobs\Concerns;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportStatusEnum;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Services\AnimeImport\BaseImportReservation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

trait TracksImportLog
{
    private ?BaseImportReservation $baseReservation = null;
    private ?int $pendingImportLogId = null;

    abstract protected function jobType(): ImportJobTypeEnum;

    public function dispatchTracked(int $malId, ?int $animeId = null): void
    {
        $userId = auth()->id();
        $log = $this->createPendingLog($malId, $animeId, $userId === null ? null : (int) $userId);
        $this->pendingImportLogId = $log->id;

        try {
            Bus::dispatch($this);
        } catch (Throwable $exception) {
            if ($log->refresh()->status === ImportStatusEnum::Pending) {
                $log->markAsFailed('Не вдалося поставити завдання в чергу.');
            }

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $error = $exception?->getMessage() ?: 'Завдання не вдалося виконати.';

        if ($this->baseReservation) {
            $this->baseReservation->cancel($error);

            return;
        }

        if ($this->pendingImportLogId) {
            ImportLog::query()
                ->whereIn('status', [ImportStatusEnum::Pending, ImportStatusEnum::Running])
                ->find($this->pendingImportLogId)
                ?->markAsFailed($error);
        }

        $this->failUnfinishedAttempts($error);
    }

    protected function resolveAnimeOrSkip(int $animeId, ImportLog $importLog): ?Anime
    {
        $anime = Anime::query()->find($animeId);

        if (! $anime) {
            Log::warning(class_basename($this) . ": Anime ID {$animeId} not found.");
            $importLog->markAsFailed("Аніме з ID {$animeId} не знайдено.");

            return null;
        }

        return $anime;
    }

    protected function runWithImportLog(?Anime $anime, \Closure $callback, ?int $malId = null): void
    {
        $jobName = class_basename($this);

        $importLog = $this->baseReservation
            ? $this->baseReservation->start($this->job)
            : $this->startImportLog($anime, $malId);

        if (!$importLog) {
            return;
        }

        try {
            $callback($importLog);

            if ($importLog->status === ImportStatusEnum::Running) {
                $importLog->markAsCompleted();
            }
        } catch (Throwable $e) {
            Log::error("{$jobName}: Failed — {$e->getMessage()}");
            if ($this->baseReservation) {
                $this->baseReservation->failAttempt($importLog, $e->getMessage(), $this->job, $this->tries ?? 1);
            } else {
                $importLog->markAsFailed($e->getMessage());
            }

            throw $e;
        }
    }

    private function createPendingLog(?int $malId, ?int $animeId, ?int $userId = null): ImportLog
    {
        return ImportLog::query()->create([
            'job_type' => $this->jobType(),
            'anime_id' => $animeId,
            'mal_id' => $malId,
            'user_id' => $userId,
            'status' => ImportStatusEnum::Pending,
        ]);
    }

    /**
     * Close logs left running by an attempt that the worker killed, for example on timeout.
     */
    private function failUnfinishedAttempts(string $error): void
    {
        $jobUuid = $this->job?->uuid();
        if (! $jobUuid) {
            return;
        }

        ImportLog::query()
            ->where('status', ImportStatusEnum::Running)
            ->where('metadata->job_uuid', $jobUuid)
            ->get()
            ->each(fn (ImportLog $log) => $log->markAsFailed($error));
    }

    private function startImportLog(?Anime $anime, ?int $malId): ImportLog
    {
        $importLog = $this->pendingImportLogId
            ? ImportLog::query()->where('status', ImportStatusEnum::Pending)->find($this->pendingImportLogId)
            : null;
        $importLog ??= $this->createPendingLog($malId ?? $anime?->mal_id, $anime?->id);

        $this->failUnfinishedAttempts('Попередню спробу перервано до завершення.');

        if ($jobUuid = $this->job?->uuid()) {
            $importLog->metadata = [...($importLog->metadata ?? []), 'job_uuid' => $jobUuid];
        }

        $importLog->markAsRunning();

        return $importLog;
    }
}
