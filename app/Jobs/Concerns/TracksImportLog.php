<?php

namespace App\Jobs\Concerns;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportStatusEnum;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

trait TracksImportLog
{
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

    protected function runWithImportLog(?Anime $anime, \Closure $callback, ?int $malId = null, bool $trackSync = true): void
    {
        $jobName = class_basename($this);

        $importLog = $this->pendingImportLogId
            ? ImportLog::query()->where('status', ImportStatusEnum::Pending)->find($this->pendingImportLogId)
            : null;
        $importLog ??= $this->createPendingLog($malId ?? $anime?->mal_id, $anime?->id);

        $this->failUnfinishedAttempts('Попередню спробу перервано до завершення.');

        if ($jobUuid = $this->job?->uuid()) {
            $importLog->metadata = [...($importLog->metadata ?? []), 'job_uuid' => $jobUuid];
        }

        $importLog->markAsRunning();

        try {
            $callback($importLog);

            if ($importLog->status === ImportStatusEnum::Running) {
                $importLog->markAsCompleted();
                if ($trackSync) {
                    $anime?->markAsSynced();
                }
            }
        } catch (Throwable $e) {
            Log::error("{$jobName}: Failed — {$e->getMessage()}");
            $importLog->markAsFailed($e->getMessage());
            if ($trackSync) {
                $anime?->markSyncFailed();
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
}
