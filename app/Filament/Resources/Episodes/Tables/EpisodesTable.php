<?php

namespace App\Filament\Resources\Episodes\Tables;

use App\Domain\AnimeImport\Actions\ImportEpisodeTitleAction;
use App\Domain\AnimeImport\Jobs\ImportAniDbEpisodeTitlesJob;
use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Filament\Actions\ImportRun;
use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Actions\UpdateProfileDetailsBulkAction;
use App\Filament\Concerns\HasLastChangeColumn;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Models\Episode;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EpisodesTable
{
    use HasLastChangeColumn;

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('anime.title')
                    ->label('Аніме')
                    ->limit(30)
                    ->sortable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn('anime_id', Anime::query()->searchAnyTitle($search)->select('animes.id'))),
                TextColumn::make('number')
                    ->label('№')
                    ->sortable(),
                TextColumn::make('display_title')
                    ->label('Назва')
                    ->state(fn (Episode $record): ?string => self::titles($record)[0] ?? null)
                    ->description(fn (Episode $record): ?string => implode(' · ', array_slice(self::titles($record), 1)) ?: null)
                    ->wrap()
                    ->searchable(['title', 'title_en', 'title_uk', 'title_ja'])
                    // Sort by the shown title, ignoring opening quotes.
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                        "REPLACE(COALESCE(NULLIF(title_uk, ''), NULLIF(title_en, ''), title), '«', '') " . ($direction === 'desc' ? 'desc' : 'asc'),
                    )),
                TextColumn::make('title')
                    ->label('Назва (ромадзі)')
                    ->limit(40)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('title_en')
                    ->label('Назва (EN)')
                    ->limit(40)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('aired')
                    ->label('Дата виходу')
                    ->date()
                    ->sortable(),
                TextColumn::make('rating')
                    ->label('Оцінка')
                    ->tooltip('Оцінка глядачів MAL від 1 до 5')
                    ->numeric(decimalPlaces: 1)
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge(),
                self::lastChangeColumn(),
                TextColumn::make('deleted_at')
                    ->label('Стан')
                    ->badge()
                    ->formatStateUsing(fn ($state): ?string => $state ? 'Видалено' : null)
                    ->color('danger')
                    ->placeholder('')
                    ->visible(fn (ListEpisodes $livewire): bool => filled($livewire->getTableFilterState('trashed')['value'] ?? null))
                    ->sortable(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('anime_id')->orderBy('number'))
            ->filters([
                AnimeOptions::configureFilter(
                    SelectFilter::make('anime_id')->relationship('anime', 'title'),
                    static fn (AnimeBuilder $query): AnimeBuilder => $query->withAddedEpisodes(),
                )
                    ->label('Аніме'),
                SelectFilter::make('type')
                    ->label('Тип')
                    ->options(EpisodeTypeEnum::class),
                TernaryFilter::make('title_uk')
                    ->label('Переклад')
                    ->placeholder('Усі')
                    ->trueLabel('Перекладено')
                    ->falseLabel('Не перекладено')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('title_uk')->where('title_uk', '!=', ''),
                        false: fn ($query) => $query->where(fn ($q) => $q->whereNull('title_uk')->orWhere('title_uk', '')),
                        blank: fn ($query) => $query,
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip('Переглянути'),
                EditAction::make()->iconButton()->tooltip('Редагувати'),
                RestoreAction::make()->iconButton()->tooltip('Відновити'),
                ActionGroup::make([
                    UpdateProfileDetailsAction::make(),
                    Action::make('import_anidb_title')
                        ->label('Імпорт назви AniDB')
                        ->icon(Heroicon::OutlinedTag)
                        ->color('info')
                        ->visible()
                        ->action(function (Episode $record, ImportEpisodeTitleAction $importTitles): void {
                            $imported = $importTitles->handle($record, force: true);

                            Notification::make()
                                ->title($imported ? 'Назву епізоду імпортовано' : 'Назву не знайдено в AniDB')
                                ->status($imported ? 'success' : 'warning')
                                ->send();
                        }),
                ])
                    ->icon(Heroicon::OutlinedEllipsisVertical)
                    ->tooltip('Більше дій'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    UpdateProfileDetailsBulkAction::make(),
                    BulkAction::make('importAniDbTitles')
                        ->label('Імпорт назв AniDB')
                        ->icon(Heroicon::OutlinedTag)
                        ->requiresConfirmation()
                        ->modalHeading('Імпортувати назви вибраних епізодів з AniDB?')
                        ->modalDescription('Наявні українські назви залишаться без змін. Епізоди аніме без AniDB ID буде пропущено.')
                        ->modalSubmitActionLabel('Імпортувати')
                        ->action(fn (Collection $records) => self::queueAniDbTitles($records))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    /** @param Collection<int, Episode> $episodes */
    private static function queueAniDbTitles(Collection $episodes): void
    {
        $animes = Anime::query()->withAniDbId()->with('externalIds')->findMany($episodes->pluck('anime_id')->unique())
            ->filter(fn (Anime $anime): bool => $anime->importableAniDbId() !== null);
        $episodes = $episodes->filter(fn (Episode $episode): bool => ! $episode->trashed()
            && blank($episode->title_uk)
            && $animes->contains($episode->anime_id));

        if ($episodes->isEmpty()) {
            Notification::make()->title('Немає епізодів для імпорту назв')->warning()->send();

            return;
        }

        ImportRun::start("Епізодів у черзі — {$episodes->count()}", function () use ($animes, $episodes): void {
            foreach ($animes as $anime) {
                $episodeIds = array_values($episodes->where('anime_id', $anime->id)->map(fn (Episode $episode): int => $episode->id)->all());
                if ($episodeIds !== []) {
                    (new ImportAniDbEpisodeTitlesJob($anime->id, episodeIds: $episodeIds))->dispatchTracked($anime->mal_id, $anime->id);
                }
            }
        });
    }

    /**
     * Distinct titles, Ukrainian first.
     *
     * @return list<string>
     */
    private static function titles(Episode $episode): array
    {
        return array_values(array_unique(array_filter([$episode->title_uk, $episode->title_en, $episode->title])));
    }
}
