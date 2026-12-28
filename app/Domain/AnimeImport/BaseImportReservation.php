<?php

namespace App\Domain\AnimeImport;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Models\ImportLog;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class BaseImportReservation
{
    public const string OPERATION = 'base_import';

    public function __construct(
        public int $malId,
        public string $operationId,
        public string $runId,
    ) {}

    public function cancel(string $message, bool $pendingOnly = false): void
    {
        DB::transaction(function () use ($message, $pendingOnly): void {
            $log = $this->attempts()->lockForUpdate()->first();
            if ($log && ($log->status === ImportStatusEnum::Pending || (!$pendingOnly && $log->status === ImportStatusEnum::Running))) {
                $log->markAsFailed($message);
            }
        });
    }

    public function failAttempt(ImportLog $log, string $message, ?Job $worker, int $tries): void
    {
        DB::transaction(function () use ($log, $message, $worker, $tries): void {
            $attempt = $this->attempts()->lockForUpdate()->first();
            if (!$attempt || !$attempt->is($log) || $attempt->status !== ImportStatusEnum::Running) {
                return;
            }

            $attempt->markAsFailed($message);
            if ($worker && !$worker instanceof SyncJob && $worker->attempts() < $tries) {
                $this->nextAttempt($attempt);
            }
        });
    }

    /** @return Builder<ImportLog> */
    public static function logs(): Builder
    {
        return ImportLog::query()
            ->where('job_type', ImportJobTypeEnum::ImportAnime)
            ->where('metadata->operation', self::OPERATION);
    }

    public function start(?Job $worker): ?ImportLog
    {
        return self::synchronized($this->malId, fn (): ?ImportLog => $this->claimAttempt($worker));
    }

    /**
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    public static function synchronized(int $malId, Closure $operation): mixed
    {
        $store = Cache::store(config('services.anime_import.cache_store'))->getStore();
        if (!$store instanceof LockProvider) {
            throw new LogicException('Base imports require a shared cache with atomic locks.');
        }

        return $store->lock("anime:reserve:{$malId}", 30)->block(5, $operation);
    }

    /** @return Builder<ImportLog> */
    private function attempts(): Builder
    {
        return ImportLog::query()
            ->where('mal_id', $this->malId)
            ->where('job_type', ImportJobTypeEnum::ImportAnime)
            ->where('metadata->operation_id', $this->operationId)
            ->latest('id');
    }

    private function claimAttempt(?Job $worker): ?ImportLog
    {
        return DB::transaction(function () use ($worker): ?ImportLog {
            $log = $this->attempts()->lockForUpdate()->first();
            if (!$log) {
                return null;
            }

            $superseded = self::logs()
                ->where('mal_id', $this->malId)
                ->where('id', '>', $log->id)
                ->exists();
            if ($superseded) {
                if (in_array($log->status, [ImportStatusEnum::Pending, ImportStatusEnum::Running], true)) {
                    $log->markAsFailed('Для цього MAL ID вже створено новіший імпорт.');
                }

                return null;
            }

            $uuid = $worker?->uuid();
            $attempt = $worker?->attempts() ?? 1;
            $sameJob = $uuid !== null && ($log->metadata['job_uuid'] ?? null) === $uuid;
            if ($log->status === ImportStatusEnum::Failed && $sameJob && $attempt === 1) {
                // queue:retry resets the attempt counter and retains the original UUID.
                $log = $this->nextAttempt($log);
            } elseif ($log->status === ImportStatusEnum::Running && $sameJob
                && $attempt > ($log->metadata['attempt'] ?? 0)
            ) {
                $log->markAsFailed('Попередню спробу перервано до завершення.');
                $log = $this->nextAttempt($log);
            }

            if ($log->status !== ImportStatusEnum::Pending) {
                return null;
            }

            $log->metadata = [...($log->metadata ?? []), 'job_uuid' => $uuid, 'attempt' => $attempt];
            $log->markAsRunning();

            return $log;
        });
    }

    private function nextAttempt(ImportLog $previous): ImportLog
    {
        return ImportLog::query()->create([
            'mal_id' => $this->malId,
            'anime_id' => $previous->anime_id,
            'job_type' => $previous->job_type,
            'user_id' => $previous->user_id,
            'metadata' => $previous->metadata,
            'status' => ImportStatusEnum::Pending,
        ]);
    }
}
