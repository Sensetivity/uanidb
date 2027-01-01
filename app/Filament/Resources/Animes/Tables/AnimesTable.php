<?php

namespace App\Filament\Resources\Animes\Tables;

use App\Domain\AnimeImport\Jobs\ImportAniDbEpisodeTitlesJob;
use App\Domain\AnimeImport\Jobs\ImportAniDbTitlesJob;
use App\Domain\AnimeImport\Jobs\ImportCharactersStaffJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\AnimeImport\Jobs\ImportProfileDetailsJob;
use App\Domain\AnimeImport\Jobs\ImportVideosJob;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Localization\Jobs\TranslateAnimeJob;
use App\Filament\Actions\ImportRun;
use App\Filament\Actions\ReimportAnimeAction;
use App\Filament\Concerns\HasLastChangeColumn;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Models\Episode;
use App\Models\Season;
use BackedEnum;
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
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class AnimesTable
{
    use HasLastChangeColumn;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['premiereSeasons', 'media', 'ukrainianTitles']))
            ->columns([
                ImageColumn::make('poster')
                    ->label('Постер')
                    ->state(fn (Anime $record): ?string => $record->poster_url)
                    ->width(40)
                    ->height(56)
                    ->defaultImageUrl(null),
                TextColumn::make('title')
                    ->label('Назва')
                    ->state(fn (Anime $record): string => $record->displayTitles()[0])
                    ->description(fn (Anime $record): ?string => ($title = $record->displayTitles()[1]) === null ? null : Str::limit($title, 40))
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchTitleOrMalId($search))
                    ->sortable()
                    ->limit(40),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->sortable(),
                TextColumn::make('premiere_season')
                    ->label('Сезон')
                    ->state(fn (Anime $record): ?string => $record->premiereSeasons->first()?->name)
                    ->placeholder('—')
                    ->tooltip(fn (Anime $record): ?string => implode(' · ', array_filter([
                        $record->aired_from?->format('d.m.Y'),
                        ($schedule = $record->broadcastSchedule())
                            ? "{$schedule['kyiv']} (Київ) / {$schedule['japan']} (Японія)"
                            : $record->broadcast,
                    ])) ?: null),
                TextColumn::make('aired_from')
                    ->label('Рік прем’єри')
                    ->date('Y')
                    ->sortable(),
                TextColumn::make('episode_count')
                    ->label('Усього епізодів')
                    ->placeholder('—')
                    ->sortable(),
                self::lastChangeColumn(),
                TextColumn::make('deleted_at')
                    ->label('Стан')
                    ->badge()
                    ->formatStateUsing(fn ($state): ?string => $state ? 'Видалено' : null)
                    ->color('danger')
                    ->placeholder('')
                    ->toggleable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Створено')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Тип')
                    ->options(AnimeTypeEnum::class),
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(AnimeStatusEnum::class),
                self::periodFilter(),
                TernaryFilter::make('synopsis_uk')
                    ->label('Переклад')
                    ->placeholder('Усі')
                    ->trueLabel('Перекладено')
                    ->falseLabel('Не перекладено')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('synopsis_uk')->where('synopsis_uk', '!=', ''),
                        false: fn ($query) => $query->where(fn ($q) => $q->whereNull('synopsis_uk')->orWhere('synopsis_uk', '')),
                        blank: fn ($query) => $query,
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip('Переглянути'),
                EditAction::make()->iconButton()->tooltip('Редагувати'),
                ReimportAnimeAction::make()->iconButton()->tooltip('Оновити з MAL'),
                RestoreAction::make()->iconButton()->tooltip('Відновити'),
                ActionGroup::make([
                    self::dispatchAction(
                        'translate',
                        'Перекласти',
                        Heroicon::OutlinedLanguage,
                        'Переклад поставлено в чергу',
                        fn (Anime $record): TranslateAnimeJob => new TranslateAnimeJob($record->id, withEpisodes: true)
                    ),
                    self::dispatchAction(
                        'reimport_episodes',
                        'Повторний імпорт епізодів',
                        Heroicon::OutlinedFilm,
                        'Імпорт епізодів поставлено в чергу',
                        fn (Anime $record): ImportEpisodesJob => new ImportEpisodesJob($record->id),
                        'gray'
                    )->hidden(fn (Anime $record): bool => ! $record->type->supportsEpisodes()),
                    Action::make('import_episode_details')
                        ->label('Описи епізодів з MAL')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->color('gray')
                        ->visible(fn (Anime $record): bool => ! $record->trashed() && $record->mal_id > 0 && $record->type->supportsEpisodes())
                        ->requiresConfirmation()
                        ->modalHeading('Завантажити описи епізодів з MAL?')
                        ->modalDescription('Заповняться лише порожні описи й тривалість. Кожен епізод — окремий запит, приблизно один за секунду.')
                        ->modalSubmitActionLabel('Завантажити')
                        ->action(fn (Anime $record) => self::queueEpisodeDetails($record)),
                    self::dispatchAction(
                        'reimport_characters',
                        'Повторний імпорт персонажів',
                        Heroicon::OutlinedUsers,
                        'Імпорт персонажів поставлено в чергу',
                        fn (Anime $record): ImportCharactersStaffJob => new ImportCharactersStaffJob($record->id),
                        'gray'
                    ),
                    self::dispatchAction(
                        'reimport_videos',
                        'Повторний імпорт відео',
                        Heroicon::OutlinedVideoCamera,
                        'Імпорт відео поставлено в чергу',
                        fn (Anime $record): ImportVideosJob => new ImportVideosJob($record->id),
                        'gray'
                    ),
                    self::dispatchAction(
                        'import_anidb_titles',
                        'Імпорт назв AniDB',
                        Heroicon::OutlinedTag,
                        'Імпорт назв AniDB поставлено в чергу',
                        fn (Anime $record): ImportAniDbTitlesJob => new ImportAniDbTitlesJob($record->id),
                        'info'
                    ),
                    self::dispatchAction(
                        'import_anidb_episode_titles',
                        'Імпорт назв епізодів AniDB',
                        Heroicon::OutlinedQueueList,
                        'Імпорт назв епізодів AniDB поставлено в чергу',
                        fn (Anime $record): ImportAniDbEpisodeTitlesJob => new ImportAniDbEpisodeTitlesJob($record->id),
                        'info'
                    )->hidden(fn (Anime $record): bool => ! $record->type->supportsEpisodes()),
                ])
                    ->icon(Heroicon::OutlinedEllipsisVertical)
                    ->tooltip('Більше дій'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_translate')
                        ->label('Перекласти обрані')
                        ->icon(Heroicon::OutlinedLanguage)
                        ->visible()
                        ->action(function (Collection $records): void {
                            ImportRun::start('Переклад поставлено в чергу', function () use ($records): void {
                                /** @var Anime $record */
                                foreach ($records as $record) {
                                    (new TranslateAnimeJob($record->id, withEpisodes: true))
                                        ->dispatchTracked($record->mal_id, $record->id);
                                }
                            });
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    private static function dispatchAction(
        string $name,
        string $label,
        string|BackedEnum $icon,
        string $notification,
        \Closure $makeJob,
        ?string $color = null,
    ): Action {
        $action = Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(fn (Anime $record): bool => ! $record->trashed())
            ->action(function (Anime $record) use ($makeJob, $notification): void {
                ImportRun::start($notification, function () use ($record, $makeJob): void {
                    $makeJob($record)->dispatchTracked($record->mal_id, $record->id);
                });
            });

        if ($color) {
            $action->color($color);
        }

        return $action;
    }

    private static function periodFilter(): Filter
    {
        return Filter::make('period')
            ->schema([
                Select::make('season_of_year')
                    ->label('Сезон')
                    ->placeholder('Усі сезони')
                    ->options(SeasonOfYearEnum::class),
                Select::make('year')
                    ->label('Рік')
                    ->placeholder('Усі роки')
                    ->searchable()
                    ->options(fn (): array => Season::query()
                        ->select('year')
                        ->union(Anime::withTrashed()->whereNotNull('aired_from')->selectRaw('SUBSTR(aired_from, 1, 4) AS year'))
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->all()),
            ])
            ->query(fn (AnimeBuilder $query, array $data): AnimeBuilder => $query->byPeriod(
                SeasonOfYearEnum::tryFrom((int) ($data['season_of_year'] ?? 0)),
                filled($data['year'] ?? null) ? (int) $data['year'] : null,
            ))
            ->indicateUsing(function (array $data): array {
                $season = SeasonOfYearEnum::tryFrom((int) ($data['season_of_year'] ?? 0));

                return array_filter([
                    'season_of_year' => $season?->getLabel(),
                    'year' => filled($data['year'] ?? null) ? 'Рік ' . (int) $data['year'] : null,
                ]);
            });
    }

    private static function queueEpisodeDetails(Anime $anime): void
    {
        $episodes = Episode::query()->withMissingDetails()->where('anime_id', $anime->id)->orderBy('number')->get();
        $episodes->each(fn (Episode $episode) => ImportProfileDetailsJob::dispatch($episode));

        Notification::make()
            ->title($episodes->isEmpty() ? 'Немає епізодів без опису чи тривалості' : "Епізодів у черзі — {$episodes->count()}")
            ->status($episodes->isEmpty() ? 'warning' : 'success')
            ->send();
    }
}
