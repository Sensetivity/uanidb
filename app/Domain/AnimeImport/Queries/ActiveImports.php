<?php

namespace App\Domain\AnimeImport\Queries;

use App\Domain\AnimeImport\BaseImportReservation;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Models\ImportLog;
use Illuminate\Database\Eloquent\Builder;

class ActiveImports
{
    /** @return Builder<ImportLog> */
    public static function forBaseImport(int $malId): Builder
    {
        return self::active(BaseImportReservation::logs())->where('mal_id', $malId);
    }

    /** @return Builder<ImportLog> Correlated with the outer animes query. */
    public static function query(): Builder
    {
        return self::active(ImportLog::query())
            ->where(fn (Builder $identity) => $identity
                ->whereColumn('import_logs.anime_id', 'animes.id')
                ->orWhereColumn('import_logs.mal_id', 'animes.mal_id'));
    }

    /** @return Builder<ImportLog> */
    public static function running(): Builder
    {
        return self::whereRunning(ImportLog::query());
    }

    /**
     * @param Builder<ImportLog> $logs
     *
     * @return Builder<ImportLog>
     */
    private static function active(Builder $logs): Builder
    {
        return $logs->where(fn (Builder $active) => $active
            ->where('status', ImportStatusEnum::Pending)
            ->orWhere(fn (Builder $running): Builder => self::whereRunning($running)));
    }

    /**
     * A killed worker leaves its log running, so runs older than an hour do not count.
     * A queued job can wait longer than that and never expires here.
     *
     * @param Builder<ImportLog> $logs
     *
     * @return Builder<ImportLog>
     */
    private static function whereRunning(Builder $logs): Builder
    {
        return $logs->where('status', ImportStatusEnum::Running)->where('started_at', '>=', now()->subHour());
    }
}
