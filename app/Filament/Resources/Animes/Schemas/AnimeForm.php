<?php

namespace App\Filament\Resources\Animes\Schemas;

use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Models\Anime;
use App\Models\Season;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AnimeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                self::mainSection(),
                self::airingSection(),
                self::synopsisSection(),
                self::classificationSection(),
                self::imageSection(),
                self::statisticsSection(),
                Repeater::make('links')
                    ->visibleOn('create')
                    ->label('Пов’язані аніме')
                    ->addActionLabel('Додати зв’язок')
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->schema(RelatedAnimeFields::make())
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    private static function airingSection(): Section
    {
        return Section::make('Показ')
            ->schema([
                DatePicker::make('aired_from')
                    ->label('Початок показу'),
                DatePicker::make('aired_to')
                    ->label('Кінець показу'),
                self::premiereSeasonField(),
                TextInput::make('broadcast')
                    ->label('Час показу в Японії')
                    ->placeholder('Mondays at 17:00 (JST)')
                    ->helperText('Київський час показується лише для запису в такому форматі.')
                    ->maxLength(100),
                TextInput::make('episode_count')
                    ->label('Усього епізодів')
                    ->helperText('Скільки епізодів має аніме загалом. Самі епізоди додаються у вкладці «Епізоди».')
                    ->integer()
                    ->minValue(1),
                TextInput::make('duration')
                    ->label('Тривалість епізоду')
                    ->integer()
                    ->minValue(1)
                    ->suffix('хв'),
            ])
            ->columns(2)
            ->collapsible()
            ->columnSpanFull();
    }

    private static function classificationSection(): Section
    {
        return Section::make('Класифікація')
            ->schema([
                Select::make('genres')
                    ->label('Жанри')
                    ->multiple()
                    ->relationship('genres', 'name')
                    ->preload()
                    ->searchable(),
                Select::make('themes')
                    ->label('Теми')
                    ->multiple()
                    ->relationship('themes', 'name')
                    ->preload()
                    ->searchable(),
                Select::make('licensors')
                    ->label('Ліцензіари')
                    ->multiple()
                    ->relationship('licensors', 'name')
                    ->searchable(),
            ])
            ->collapsible()
            ->columnSpanFull();
    }

    private static function imageSection(): Section
    {
        return Section::make('Постер')
            ->schema([
                TextInput::make('source_image_url')
                    ->label('URL джерела зображення')
                    ->url()
                    ->maxLength(255),
                FileUpload::make('main_poster_upload')
                    ->label('Головний постер')
                    ->image()
                    ->imageEditor()
                    ->disk('public')
                    ->directory('anime-posters')
                    ->visibility('public')
                    ->maxSize(5120),
            ])
            ->collapsible()
            ->columnSpanFull();
    }

    private static function mainSection(): Section
    {
        return Section::make('Основне')
            ->schema([
                TextInput::make('mal_id')
                    ->label('MAL ID')
                    ->disabledOn('edit')
                    ->numeric()
                    ->required()
                    ->unique()
                    ->validationMessages(['unique' => 'Аніме з таким MAL ID вже є. Якщо його немає у списку, перевірте видалені.']),
                TextInput::make('title')
                    ->label('Назва')
                    ->disabledOn('edit')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Тип')
                    ->options(AnimeTypeEnum::class)
                    ->required(),
                Select::make('status')
                    ->label('Статус')
                    ->options(AnimeStatusEnum::class)
                    ->required(),
                Select::make('source_type')
                    ->label('Першоджерело')
                    ->options(SourceTypeEnum::class),
                Select::make('rating')
                    ->label('Віковий рейтинг')
                    ->options(AnimeRatingEnum::class),
            ])
            ->columns(2)
            ->collapsible()
            ->columnSpanFull();
    }

    /**
     * The premiere is a mark on the link to a season, so the linker moves it instead of the form.
     */
    private static function premiereSeasonField(): Select
    {
        return Select::make('premiere_season')
            ->label('Сезон прем’єри')
            ->options(static fn (): array => Season::query()
                ->orderByDesc('year')->orderByDesc('season_of_year')
                ->get()
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->dehydrated(false)
            ->loadStateFromRelationshipsUsing(static function (Select $component, Anime $record): void {
                $component->state($record->premiereSeasons()->first()?->id);
            })
            ->saveRelationshipsUsing(static function (Anime $record, int|string|null $state, AnimeSeasonLinker $linker): void {
                $current = $record->premiereSeasons()->first();
                if ((int) $state === (int) $current?->id) {
                    return;
                }

                if (blank($state)) {
                    $record->seasons()->detach($current);

                    return;
                }

                $linker->setPremiere($record, Season::query()->findOrFail((int) $state));
            });
    }

    private static function statisticsSection(): Section
    {
        return Section::make('Статистика MAL')
            ->schema([
                TextInput::make('score')
                    ->label('Оцінка')
                    ->numeric()
                    ->step(0.01)
                    ->readOnly(),
                TextInput::make('rank')
                    ->label('Рейтинг')
                    ->numeric()
                    ->readOnly(),
                TextInput::make('popularity')
                    ->label('Популярність')
                    ->numeric()
                    ->step(0.01)
                    ->readOnly(),
            ])
            ->columns(3)
            ->collapsible()
            ->columnSpanFull();
    }

    private static function synopsisSection(): Section
    {
        return Section::make('Описи')
            ->schema([
                Textarea::make('synopsis_uk')
                    ->label('Опис (українською)')
                    ->rows(5),
                Textarea::make('synopsis')
                    ->label('Опис')
                    ->rows(5),
            ])
            ->collapsible()
            ->columnSpanFull();
    }
}
