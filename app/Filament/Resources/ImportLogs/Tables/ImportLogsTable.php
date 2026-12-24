<?php

namespace App\Filament\Resources\ImportLogs\Tables;

use App\Enums\ImportJobTypeEnum;
use App\Enums\ImportSourceEnum;
use App\Enums\ImportStatusEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\ImportLog;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ImportLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('anime'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('job_type')
                    ->label('Тип завдання')
                    ->badge()
                    ->sortable(),
                TextColumn::make('source')
                    ->label('Джерело')
                    ->state(fn (ImportLog $record): ?ImportSourceEnum => $record->source())
                    ->placeholder('Невідомо')
                    ->badge(),
                TextColumn::make('anime.title')
                    ->label('Аніме')
                    ->searchable()
                    ->limit(30)
                    ->url(fn ($record): ?string => $record->anime_id
                        ? AnimeResource::getUrl('view', ['record' => $record->anime_id])
                        : null),
                TextColumn::make('mal_id')
                    ->label('MAL ID')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->sortable(),
                TextColumn::make('started_at')
                    ->label('Початок')
                    ->dateTime('d.m H:i:s')
                    ->dateTimeTooltip('d.m.Y H:i:s T')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('duration')
                    ->label('Тривалість')
                    ->state(static function (ImportLog $record): ?string {
                        if (!$record->started_at || !$record->completed_at) {
                            return null;
                        }

                        $seconds = (int) $record->started_at->diffInSeconds($record->completed_at);

                        return match (true) {
                            $seconds >= 3600 => sprintf('%d год %d хв %d с', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60),
                            $seconds >= 60 => sprintf('%d хв %d с', intdiv($seconds, 60), $seconds % 60),
                            default => $seconds . ' с',
                        };
                    })
                    ->placeholder('—'),
                TextColumn::make('completed_at')
                    ->label('Завершення')
                    ->dateTime('d.m H:i:s')
                    ->dateTimeTooltip('d.m.Y H:i:s T')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('error_message')
                    ->label('Помилка')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Створено')
                    ->dateTime('d.m H:i:s')
                    ->dateTimeTooltip('d.m.Y H:i:s T')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Джерело')
                    ->attribute('metadata->source')
                    ->options(ImportSourceEnum::class),
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(ImportStatusEnum::class),
                SelectFilter::make('job_type')
                    ->label('Тип завдання')
                    ->options(ImportJobTypeEnum::class),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
            ]);
    }
}
