<?php

namespace App\Filament\Resources\ImportLogs\Tables;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Models\Anime;
use App\Models\ImportLog;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ImportLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('anime'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('job_type')
                    ->label('Тип завдання')
                    ->description(fn (ImportLog $record): ?string => CatalogIssueEnum::tryFrom($record->metadata['catalog_issue'] ?? '')?->actionLabel())
                    ->badge()
                    ->sortable(),
                TextColumn::make('source')
                    ->label('Джерело')
                    ->state(fn (ImportLog $record): ?ImportSourceEnum => $record->source())
                    ->placeholder('Невідомо')
                    ->badge(),
                TextColumn::make('anime.title')
                    ->label('Аніме')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn('anime_id', Anime::query()->searchAnyTitle($search)->select('animes.id')))
                    ->limit(30)
                    ->url(fn ($record): ?string => $record->anime_id
                        ? AnimeResource::getUrl('view', ['record' => $record->anime_id])
                        : null),
                TextColumn::make('mal_id')
                    ->label('MAL ID')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->description(fn (ImportLog $record): ?string => $record->error_message
                        ? Str::limit($record->error_message, 45)
                        : null)
                    ->wrap()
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
                Action::make('progress')
                    ->label('Усі етапи запуску')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->iconButton()
                    ->tooltip('Усі етапи запуску')
                    ->visible(fn (ImportLog $record, ListImportLogs $livewire): bool => filled($record->metadata['run_id'] ?? null) && blank($livewire->run))
                    ->url(fn (ImportLog $record): ?string => isset($record->metadata['run_id'])
                        ? ImportLogResource::getUrl('index', ['run' => $record->metadata['run_id']])
                        : null),
                ViewAction::make()->iconButton()->tooltip('Переглянути'),
            ]);
    }
}
