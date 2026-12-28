<?php

namespace App\Filament\Concerns;

use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;

trait HasProfileDetailsFilters
{
    /** @return array{TernaryFilter, TernaryFilter} */
    private static function profileDetailsFilters(): array
    {
        return [
            TernaryFilter::make('about')
                ->label('Біографія')
                ->placeholder('Усі')
                ->trueLabel('Є')
                ->falseLabel('Немає')
                ->queries(
                    true: fn (Builder $query) => $query->where('about', '!=', ''),
                    false: fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('about')->orWhere('about', '')),
                    blank: fn (Builder $query): Builder => $query,
                ),
            TernaryFilter::make('details_synced_at')
                ->label('Дані MAL')
                ->placeholder('Усі')
                ->trueLabel('Оновлено')
                ->falseLabel('Ще не оновлено')
                ->nullable(),
        ];
    }
}
