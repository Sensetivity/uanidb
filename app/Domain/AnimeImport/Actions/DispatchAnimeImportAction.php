<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\BaseImportReservation;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\ImportRunContext;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Queries\ActiveImports;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Throwable;

final class DispatchAnimeImportAction
{
    public function handle(int $malId, bool $forceUpdate = false, bool $translate = false): bool
    {
        $reservation = BaseImportReservation::synchronized(
            $malId,
            fn (): ?BaseImportReservation => $this->reserve($malId),
        );

        if (!$reservation) {
            return false;
        }

        try {
            ImportRunContext::within($reservation->runId, static function () use ($malId, $forceUpdate, $translate, $reservation): void {
                Bus::dispatch(new ImportAnimeJob($malId, $forceUpdate, $translate, $reservation));
            });
        } catch (Throwable $exception) {
            $reservation->cancel('Не вдалося поставити завдання в чергу.', pendingOnly: true);

            throw $exception;
        }

        return true;
    }

    private function reserve(int $malId): ?BaseImportReservation
    {
        if (ActiveImports::forBaseImport($malId)->exists()) {
            return null;
        }

        $reservation = new BaseImportReservation($malId, (string) Str::uuid(), ImportRunContext::id());
        $connection = config('queue.default');
        ImportLog::query()->create([
            'mal_id' => $malId,
            'anime_id' => Anime::query()->where('mal_id', $malId)->value('id'),
            'job_type' => ImportJobTypeEnum::ImportAnime,
            'status' => ImportStatusEnum::Pending,
            'user_id' => auth()->id(),
            'metadata' => [
                'operation' => BaseImportReservation::OPERATION,
                'operation_id' => $reservation->operationId,
                'run_id' => $reservation->runId,
                'queue_connection' => $connection,
                'queue_name' => ImportQueueEnum::Imports->queue() ?? config("queue.connections.{$connection}.queue"),
            ],
        ]);

        return $reservation;
    }
}
