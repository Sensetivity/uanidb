<?php

namespace App\Filament\Resources\AnimeDescriptionBatches\Tables;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Filament\Resources\AnimeDescriptionBatches\AnimeDescriptionBatchResource;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AnimeDescriptionBatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'descriptions:id,batch_id,status']))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Партій ще немає')
            ->emptyStateDescription('Натисніть «Нова партія», щоб обрати аніме для нових описів.')
            ->recordUrl(fn (AnimeDescriptionBatch $record): string => AnimeDescriptionBatchResource::getUrl('process', ['record' => $record]))
            ->columns([
                TextColumn::make('id')->label('Партія')->prefix('№ ')->sortable(),
                TextColumn::make('created_at')->label('Створено')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('user.name')->label('Хто створив')->placeholder('Невідомо'),
                TextColumn::make('states')
                    ->label('Аніме')
                    ->state(fn (AnimeDescriptionBatch $record): array => $record->descriptions
                        ->pluck('status')->uniqueStrict()->sortBy('name')->values()->all())
                    ->formatStateUsing(fn (DescriptionStatusEnum $state, AnimeDescriptionBatch $record): string => $state->getLabel() . ': ' . $record->descriptions->where('status', $state)->count())
                    ->badge()
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('descriptions', fn (Builder $descriptions): Builder => $descriptions
                        ->whereIn('anime_id', Anime::withTrashed()->searchAnyTitle($search)->select('animes.id')))),
            ])
            ->searchPlaceholder('Назва аніме')
            ->filters([
                Filter::make('unfinished')
                    ->label('Лише незавершені')
                    ->query(fn (Builder $query) => $query->whereHas('descriptions', fn (Builder $query) => $query->whereNotIn('status', DescriptionStatusEnum::final()))),
            ])
            ->recordActions([
                Action::make('process')
                    ->label(fn (AnimeDescriptionBatch $record): string => self::isFinished($record) ? 'Відкрити' : 'Продовжити')
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->url(fn (AnimeDescriptionBatch $record): string => AnimeDescriptionBatchResource::getUrl('process', ['record' => $record])),
            ]);
    }

    /**
     * Uses the loaded rows, so that the list does not ask the database for every batch.
     */
    private static function isFinished(AnimeDescriptionBatch $batch): bool
    {
        return $batch->descriptions->every(static fn (AnimeDescription $item): bool => $item->status->isFinal());
    }
}
