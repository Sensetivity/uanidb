<?php

namespace App\Services\AnimeImport\Queries;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportStatusEnum;
use App\Models\ImportLog;
use App\Services\AnimeImport\BaseImportReservation;
use Illuminate\Database\Eloquent\Builder;

class ActiveImports
{
    /** @return Builder<ImportLog> */
    public static function forBaseImport(int $malId): Builder
    {
        return self::active()
            ->where('mal_id', $malId)
            ->where('job_type', ImportJobTypeEnum::ImportAnime)
            ->where('metadata->operation', BaseImportReservation::OPERATION);
    }

    /** @return Builder<ImportLog> Correlated with the outer animes query. */
    public static function query(): Builder
    {
        return self::active()
            ->where(fn (Builder $identity) => $identity
                ->whereColumn('import_logs.anime_id', 'animes.id')
                ->orWhereColumn('import_logs.mal_id', 'animes.mal_id'));
    }

    /** @return Builder<ImportLog> */
    private static function active(): Builder
    {
        // A queued job can wait longer than an hour. Only an interrupted run expires here.
        $cutoff = now()->subHour();

        return ImportLog::query()
            ->where(fn (Builder $active) => $active
                ->where('status', ImportStatusEnum::Pending)
                ->orWhere(fn (Builder $running) => $running->where('status', ImportStatusEnum::Running)
                    ->where('started_at', '>=', $cutoff)));
    }
}
