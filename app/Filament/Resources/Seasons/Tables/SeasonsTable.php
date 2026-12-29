<?php

namespace App\Filament\Resources\Seasons\Tables;

use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Models\Season;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class SeasonsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Сезон')
                    ->badge()
                    ->color(fn (Season $record): string|array|null => $record->season_of_year->getColor())
                    ->icon(fn (Season $record): string|BackedEnum|Htmlable|null => $record->season_of_year->getIcon())
                    ->description(fn (Season $record): ?string => $record->is_current ? 'Поточний сезон' : null)
                    ->searchable(['year'])
                    ->sortable(['year', 'season_of_year']),
                TextColumn::make('premieres_count')
                    ->label('Прем’єри')
                    ->counts('premieres')
                    ->sortable(),
                TextColumn::make('continuing_count')
                    ->label('Продовжують')
                    ->counts('continuing')
                    ->sortable(),
                TextColumn::make('deleted_at')
                    ->label('Стан')
                    ->badge()
                    ->formatStateUsing(fn ($state): ?string => $state ? 'Видалено' : null)
                    ->color('danger')
                    ->placeholder('')
                    ->toggleable()
                    ->sortable(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('year')->orderByDesc('season_of_year'))
            ->filters([
                SelectFilter::make('year')
                    ->label('Рік')
                    ->options(
                        fn () => Season::query()
                        ->select('year')
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray()
                    ),
                SelectFilter::make('season_of_year')
                    ->label('Пора року')
                    ->options(SeasonOfYearEnum::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip('Переглянути'),
                EditAction::make()->iconButton()->tooltip('Редагувати'),
                RestoreAction::make()->iconButton()->tooltip('Відновити'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
