<?php

namespace App\Filament\Resources\Animes;

use App\Filament\Resources\Animes\Pages\CreateAnime;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\CharactersRelationManager;
use App\Filament\Resources\Animes\RelationManagers\EpisodesRelationManager;
use App\Filament\Resources\Animes\RelationManagers\ExternalIdsRelationManager;
use App\Filament\Resources\Animes\RelationManagers\ExternalLinksRelationManager;
use App\Filament\Resources\Animes\RelationManagers\GenresRelationManager;
use App\Filament\Resources\Animes\RelationManagers\ProducersRelationManager;
use App\Filament\Resources\Animes\RelationManagers\PromotionVideosRelationManager;
use App\Filament\Resources\Animes\RelationManagers\RelatedAnimeRelationManager;
use App\Filament\Resources\Animes\RelationManagers\StaffRelationManager;
use App\Filament\Resources\Animes\RelationManagers\StudiosRelationManager;
use App\Filament\Resources\Animes\RelationManagers\ThemesRelationManager;
use App\Filament\Resources\Animes\RelationManagers\TitlesRelationManager;
use App\Filament\Resources\Animes\Schemas\AnimeForm;
use App\Filament\Resources\Animes\Schemas\AnimeInfolist;
use App\Filament\Resources\Animes\Tables\AnimesTable;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class AnimeResource extends Resource
{
    protected static ?string $model = Anime::class;
    protected static ?string $modelLabel = 'аніме';
    protected static string|UnitEnum|null $navigationGroup = 'Контент';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTv;
    protected static ?string $navigationLabel = 'Аніме';
    protected static ?int $navigationSort = 1;
    protected static ?string $pluralModelLabel = 'Аніме';
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return AnimeForm::configure($schema);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('ukrainianTitles');
    }

    /**
     * @param Anime $record
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        $title = $record->displayTitles()[1];

        return $title === null ? [] : ['Основна назва' => $title];
    }

    /**
     * @param Anime $record
     */
    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->displayTitles()[0];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnimes::route('/'),
            'create' => CreateAnime::route('/create'),
            'view' => ViewAnime::route('/{record}'),
            'edit' => EditAnime::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getRelations(): array
    {
        return [
            'titles' => TitlesRelationManager::class,
            StudiosRelationManager::class,
            ProducersRelationManager::class,
            GenresRelationManager::class,
            ThemesRelationManager::class,
            EpisodesRelationManager::class,
            CharactersRelationManager::class,
            'staff' => StaffRelationManager::class,
            'videos' => PromotionVideosRelationManager::class,
            'related' => RelatedAnimeRelationManager::class,
            'links' => ExternalLinksRelationManager::class,
            'external-ids' => ExternalIdsRelationManager::class,
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return AnimeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AnimesTable::configure($table);
    }

    /**
     * Called for every word of the search.
     *
     * @param AnimeBuilder $query
     *
     * @return AnimeBuilder
     */
    protected static function applyGlobalSearchAttributeConstraint(Builder $query, string $search, array $searchAttributes, bool &$isFirst): Builder
    {
        $isFirst = false;

        return $query->searchTitleOrMalId($search);
    }
}
