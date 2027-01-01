<?php

namespace App\Filament\Resources\Studios\Schemas;

use App\Domain\Catalog\Enums\DatePrecisionEnum;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class StudioInfolist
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
            ]);
    }

    private static function activeYears(Studio $studio): ?string
    {
        $years = array_map(
            static fn (mixed $date): int => CarbonImmutable::parse($date)->year,
            array_filter([$studio->animes()->min('aired_from'), $studio->animes()->max('aired_from')]),
        );

        return implode(' – ', array_unique($years)) ?: null;
    }

    private static function mainContentSection(): Section
    {
        return Section::make()
            ->schema([
                TextEntry::make('name')
                    ->hiddenLabel()
                    ->size(TextSize::Large)
                    ->weight(FontWeight::Bold),
                TextEntry::make('name_japanese')
                    ->hiddenLabel()
                    ->color('gray')
                    ->visible(fn (Studio $record): bool => filled($record->name_japanese)),

                Section::make('Статистика')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->schema([
                        Grid::make(['default' => 2, 'lg' => 5])
                            ->schema([
                                TextEntry::make('animes_count')
                                    ->label('Створила аніме')
                                    ->state(fn (Studio $record): int => $record->animes()->count())
                                    ->icon(Heroicon::OutlinedTv),
                                TextEntry::make('average_score')
                                    ->label('Середня оцінка')
                                    ->state(fn (Studio $record): mixed => $record->animes()->avg('score'))
                                    ->numeric(decimalPlaces: 2)
                                    ->icon(Heroicon::OutlinedStar)
                                    ->placeholder('—'),
                                TextEntry::make('active_years')
                                    ->label('Роки виходу аніме')
                                    ->state(fn (Studio $record): ?string => self::activeYears($record))
                                    ->icon(Heroicon::OutlinedCalendar)
                                    ->placeholder('—'),
                                TextEntry::make('produced_animes_count')
                                    ->label('Продюсувала')
                                    ->state(fn (Studio $record): int => $record->producedAnimes()->count())
                                    ->icon(Heroicon::OutlinedFilm),
                                TextEntry::make('licensed_animes_count')
                                    ->label('Ліцензувала')
                                    ->state(fn (Studio $record): int => $record->licensedAnimes()->count())
                                    ->icon(Heroicon::OutlinedDocumentCheck),
                            ]),
                    ]),

                Section::make('Опис')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->schema([
                        TextEntry::make('about')
                            ->hiddenLabel()
                            ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e($state))))
                            ->placeholder('Опис відсутній'),
                    ])
                    ->collapsible(),
            ])
            ->columnSpan(['default' => 1, 'md' => 8]);
    }

    private static function sidebarSection(): Section
    {
        return Section::make()
            ->schema([
                ImageEntry::make('logo')
                    ->hiddenLabel()
                    ->state(fn (Studio $record): ?string => $record->logo_display_url)
                    ->imageHeight(220)
                    ->imageWidth('100%')
                    ->extraImgAttributes(fn (Studio $record): array => [
                        'alt' => "Логотип {$record->name}",
                        // Most logos are dark and need a light background in the dark theme.
                        'style' => 'object-fit: contain; background: #fff; padding: 1rem; border-radius: 0.5rem;',
                    ])
                    ->placeholder('Логотип відсутній'),

                TextEntry::make('established_at')
                    ->label('Дата заснування')
                    ->formatStateUsing(fn (Studio $record): ?string => $record->established_at
                        ? ($record->established_precision ?? DatePrecisionEnum::Day)->format($record->established_at)
                        : null)
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->placeholder('—'),
                TextEntry::make('website')
                    ->label('Вебсайт')
                    ->icon(Heroicon::OutlinedGlobeAlt)
                    ->url(fn (?string $state): ?string => $state)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->placeholder('—'),
                TextEntry::make('mal_id')
                    ->label('MAL')
                    ->icon(Heroicon::OutlinedLink)
                    ->url(fn (Studio $record): ?string => $record->mal_id
                        ? "https://myanimelist.net/anime/producer/{$record->mal_id}"
                        : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->placeholder('—'),
                TextEntry::make('details_synced_at')
                    ->label('Останнє оновлення з MAL')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('Ще не оновлено'),
            ])
            ->columnSpan(['default' => 1, 'md' => 4]);
    }
}
