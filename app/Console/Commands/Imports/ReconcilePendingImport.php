<?php

namespace App\Console\Commands\Imports;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportStatusEnum;
use App\Models\ImportLog;
use App\Services\AnimeImport\BaseImportReservation;
use Illuminate\Console\Command;
use Illuminate\Queue\Jobs\InspectedJob;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class ReconcilePendingImport extends Command
{
    protected $description = 'Check one pending base import against Redis before closing an orphaned log';
    protected $signature = 'import:reconcile-pending {log : Import log ID} {--close : Mark the missing attempt as failed}';

    public function handle(): int
    {
        return DB::transaction(function (): int {
            $log = ImportLog::query()
                ->where('job_type', ImportJobTypeEnum::ImportAnime)
                ->where('metadata->operation', BaseImportReservation::OPERATION)
                ->where('status', ImportStatusEnum::Pending)
                ->where('created_at', '<', now()->subHour())
                ->lockForUpdate()
                ->find((int) $this->argument('log'));

            if (!$log) {
                $this->warn('Only pending base imports older than an hour can be checked.');

                return self::FAILURE;
            }

            $id = $log->metadata['operation_id'] ?? null;
            $connection = $log->metadata['queue_connection'] ?? null;
            $name = $log->metadata['queue_name'] ?? null;
            if (!is_string($id) || !Str::isUuid($id) || !$connection || !$name || config("queue.connections.{$connection}.driver") !== 'redis') {
                $this->warn('Cannot identify the original Redis queue and operation.');

                return self::FAILURE;
            }

            $queue = Queue::connection($connection);
            if (!$queue instanceof RedisQueue || $this->queued($queue, $name, $id)) {
                $this->warn('Job present or queue unavailable. The log was not changed.');

                return self::FAILURE;
            }

            if ($this->option('close')) {
                $log->markAsFailed('Завдання не знайдено в черзі під час звірки.');
                $this->info("Closed pending log {$log->id}.");
            } else {
                $this->info("Job missing for log {$log->id}. Use --close to mark this attempt failed.");
            }

            return self::SUCCESS;
        });
    }

    private function queued(RedisQueue $queue, string $name, string $id): bool
    {
        $matches = static fn (InspectedJob $job): bool => str_contains($job->payload['data']['command'] ?? '', $id);

        return $queue->delayedJobs($name)->contains($matches)
            || $queue->pendingJobs($name)->contains($matches)
            || $queue->reservedJobs($name)->contains($matches);
    }
}
