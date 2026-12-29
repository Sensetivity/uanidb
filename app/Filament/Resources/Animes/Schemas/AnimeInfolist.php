<?php

namespace App\Filament\Resources\Animes\Schemas;

use App\Domain\Catalog\AnimeRelationDiagram;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Models\Anime;
use App\Models\AnimeExternalLink;
use App\Models\AnimeTitle;
use Filament\Actions\Action;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class AnimeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'md' => 12])
                    ->schema([
                        self::sidebarSection(),
                        self::mainContentSection(),
                    ])
                    ->columnSpanFull(),
                Section::make('Пов’язані аніме')
                    ->id('anime-links')
                    ->extraAttributes(['style' => 'scroll-margin-top: 5rem'])
                    ->icon(Heroicon::OutlinedLink)
                    ->headerActions([
                        Action::make('manageLinks')
                            ->label('Керувати зв’язками')
                            ->icon(Heroicon::OutlinedPencilSquare)
                            ->authorize(fn (Anime $record): bool => ! $record->trashed() && AnimeResource::canEdit($record))
                            ->url(fn (Anime $record): string => AnimeResource::getUrl('edit', ['record' => $record, 'relation' => 'related']) . '#content.relationManagerTabs'),
                    ])
                    ->schema([
                        View::make('filament.animes.related')
                            ->viewData(fn (Anime $record, ViewAnime $livewire, AnimeRelationDiagram $diagram): array => $livewire->showRelationDiagram
                                ? $diagram->build($record)
                                : self::relatedAnime($record)),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Links by address, the most useful sites first. AniDB is left out when it has its own field.
     *
     * @return array<string, string>
     */
    private static function externalLinks(Anime $anime): array
    {
        $first = ['Official Site', 'Wikipedia', 'ANN', 'AniDB'];

        return $anime->externalLinks
            ->filter(static fn (AnimeExternalLink $link): bool => Str::isUrl($link->url, ['http', 'https'])
                && ($link->name !== 'AniDB' || $anime->anidb_id === null))
            ->sortBy(static fn (AnimeExternalLink $link): int => ($position = array_search($link->name, $first, true)) === false ? count($first) : $position)
            ->mapWithKeys(static fn (AnimeExternalLink $link): array => [$link->url => $link->label()])
            ->all();
    }

    private static function mainContentSection(): Section
    {
        return Section::make()
            ->schema([
                TextEntry::make('title')
                    ->hiddenLabel()
                    ->size(TextSize::Large)
                    ->weight(FontWeight::Bold),
                TextEntry::make('alternative_titles')
                    ->hiddenLabel()
                    ->state(fn (Anime $record): string => $record->titles
                        ->pluck('title')
                        ->unique()
                        ->implode(' | ') ?: '—')
                    ->color('gray'),

                Section::make('Інформація')
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 3, 'lg' => 3])
                            ->schema([
                                TextEntry::make('type')
                                    ->label('Тип')
                                    ->badge(),
                                TextEntry::make('episode_count')
                                    ->label('Епізоди')
                                    ->placeholder('—'),
                                TextEntry::make('status')
                                    ->label('Статус')
                                    ->badge(),
                                TextEntry::make('aired_from')
                                    ->label('Початок показу')
                                    ->date('d.m.Y')
                                    ->placeholder('—'),
                                TextEntry::make('aired_to')
                                    ->label('Кінець показу')
                                    ->date('d.m.Y')
                                    ->placeholder('—'),
                                TextEntry::make('duration')
                                    ->label('Тривалість')
                                    ->formatStateUsing(fn (?int $state): string => $state ? "{$state} хв." : '—')
                                    ->placeholder('—'),
                                TextEntry::make('source_type')
                                    ->label('Джерело')
                                    ->placeholder('—'),
                                TextEntry::make('rating')
                                    ->label('Рейтинг')
                                    ->placeholder('—'),
                                TextEntry::make('broadcast')
                                    ->label('Час виходу (Київ)')
                                    ->formatStateUsing(fn (Anime $record, string $state): string => $record->broadcastSchedule()['kyiv'] ?? $state)
                                    ->helperText(fn (Anime $record): ?string => ($schedule = $record->broadcastSchedule())
                                        ? "Японія: {$schedule['japan']}"
                                        : null)
                                    ->placeholder('—'),
                            ]),
                        TextEntry::make('genres_list')
                            ->label('Жанри')
                            ->state(fn (Anime $record): string => $record->genres
                                ->pluck('name')
                                ->implode(', ') ?: '—')
                            ->badge()
                            ->separator(', ')
                            ->color('primary'),
                        TextEntry::make('themes_list')
                            ->label('Теми')
                            ->state(fn (Anime $record): string => $record->themes
                                ->pluck('name')
                                ->implode(', ') ?: '—')
                            ->badge()
                            ->separator(', ')
                            ->color('gray'),
                        TextEntry::make('studios_list')
                            ->label('Студії')
                            ->state(fn (Anime $record): string => $record->studios
                                ->pluck('name')
                                ->implode(', ') ?: '—')
                            ->icon(Heroicon::OutlinedBuildingOffice),
                    ])
                    ->collapsible(),

                Section::make('Опис')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->schema([
                        TextEntry::make('synopsis')
                            ->label('Англійською')
                            ->markdown()
                            ->prose()
                            ->placeholder('Опис відсутній'),
                        TextEntry::make('synopsis_uk')
                            ->label('Українською')
                            ->markdown()
                            ->prose()
                            ->placeholder('Переклад відсутній'),
                    ])
                    ->collapsible(),

                Section::make('Медіа')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 2])
                            ->schema([
                                TextEntry::make('posters_count')
                                    ->label('Постери')
                                    ->state(fn (Anime $record): string => (string) $record->getMedia('posters')->count())
                                    ->icon(Heroicon::OutlinedPhoto)
                                    ->placeholder('0'),
                                TextEntry::make('screenshots_count')
                                    ->label('Скріншоти')
                                    ->state(fn (Anime $record): string => (string) $record->getMedia('screenshots')->count())
                                    ->icon(Heroicon::OutlinedCamera)
                                    ->placeholder('0'),
                            ]),
                    ])
                    ->collapsible()
                    ->collapsed(),

                Section::make('Українські назви')
                    ->icon(Heroicon::OutlinedLanguage)
                    ->schema([
                        TextEntry::make('ukrainian_titles')
                            ->hiddenLabel()
                            ->state(
                                fn (Anime $record): string => $record->titles
                                    ->where('language', 'uk')
                                    ->map(fn (AnimeTitle $t): string => "[{$t->source->getLabel()}] {$t->title}")
                                    ->implode("\n") ?: '—'
                            ),
                    ])
                    ->collapsible()
                    ->collapsed(),
            ])
            ->columnSpan(['default' => 1, 'md' => 8]);
    }

    /** @return array{timeline: list<Anime>, others: list<Anime>, total: int} */
    private static function relatedAnime(Anime $record): array
    {
        $columns = ['animes.id', 'title', 'type', 'mal_id', 'aired_from', 'source_image_url'];
        $links = $record->relatedAnime()
            ->orderByRaw('aired_from is null')->orderBy('aired_from')->orderBy('animes.id')
            ->get($columns);
        $prequels = $links->where('pivot.relation_type', AnimeRelationEnum::PREQUEL->value);
        $sequels = $links->where('pivot.relation_type', AnimeRelationEnum::SEQUEL->value);
        $before = $prequels->count() === 1 ? $prequels->first() : null;
        $after = $sequels->count() === 1 ? $sequels->first() : null;
        $seasonIds = array_filter([$before?->id, $after?->id]);
        $others = $links->except($seasonIds);
        $timeline = $before || $after ? array_values(array_filter([$before, $record, $after])) : [];

        $total = $links->count();
        if ($after && $prequels->isEmpty()) {
            $continuations = $after->sequels()->limit(2)->get($columns);
            $third = $continuations->count() === 1 ? $continuations->first() : null;
            if ($third && ! $third->is($record) && ! $links->contains($third)) {
                $timeline[] = $third;
                $links->push($third);
            }
        }

        $links->load(['media' => static fn ($query) => $query->where('collection_name', 'main_poster')]);

        return ['timeline' => $timeline, 'others' => array_values($others->all()), 'total' => $total];
    }

    private static function sidebarSection(): Section
    {
        return Section::make()
            ->schema([
                ImageEntry::make('poster')
                    ->hiddenLabel()
                    ->state(fn (Anime $record): ?string => $record->poster_url)
                    ->imageHeight(350)
                    ->imageWidth('100%')
                    ->extraImgAttributes([
                        'class' => 'rounded-lg object-cover w-full',
                        'style' => 'aspect-ratio: 225/350;',
                    ]),

                Section::make('Оцінка')
                    ->schema([
                        TextEntry::make('score')
                            ->hiddenLabel()
                            ->size(TextSize::Large)
                            ->weight(FontWeight::Bold)
                            ->icon(Heroicon::Star)
                            ->color('warning')
                            ->placeholder('N/A'),
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('rank')
                                    ->label('Рейтинг')
                                    ->formatStateUsing(fn (?int $state): string => $state ? "#{$state}" : '—')
                                    ->icon(Heroicon::OutlinedTrophy)
                                    ->placeholder('—'),
                                TextEntry::make('popularity')
                                    ->label('Популярність')
                                    ->icon(Heroicon::OutlinedHeart)
                                    ->placeholder('—'),
                            ]),
                    ]),

                TextEntry::make('mal_id')
                    ->label('MAL')
                    ->icon(Heroicon::OutlinedLink)
                    ->url(fn (Anime $record): ?string => $record->mal_id
                        ? "https://myanimelist.net/anime/{$record->mal_id}"
                        : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->placeholder('—'),
                TextEntry::make('anidb_id')
                    ->label('AniDB')
                    ->icon(Heroicon::OutlinedLink)
                    ->url(fn (Anime $record): ?string => $record->anidb_id
                        ? "https://anidb.net/anime/{$record->anidb_id}"
                        : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->visible(fn (Anime $record): bool => $record->anidb_id !== null),
                TextEntry::make('external_links')
                    ->label('Інші посилання')
                    ->state(fn (Anime $record): array => array_keys(self::externalLinks($record)))
                    ->formatStateUsing(fn (Anime $record, string $state): string => self::externalLinks($record)[$state])
                    ->url(fn (?string $state): ?string => $state)
                    ->openUrlInNewTab()
                    ->listWithLineBreaks()
                    ->icon(Heroicon::OutlinedLink)
                    ->color('primary')
                    ->placeholder('—'),
            ])
            ->columnSpan(['default' => 1, 'md' => 4]);
    }
}
