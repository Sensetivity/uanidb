<?php

namespace App\Filament\Resources\Genres\RelationManagers;

use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AnimesRelationManager extends RelationManager
{
    protected static string $relationship = 'animes';
    protected static ?string $title = 'Аніме';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('media'))
            ->recordTitleAttribute('title')
            ->columns([
                ImageColumn::make('poster')
                    ->label('')
                    ->state(fn (Anime $record): ?string => $record->poster_url)
                    ->height(80)
                    ->width(56),
                TextColumn::make('title')
                    ->label('Назва')
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchAnyTitle($search))
                    ->weight(FontWeight::Bold)
                    ->limit(50),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge(),
            ])
            ->filters([])
            ->headerActions([
                AttachAction::make()
                    ->recordSelect(fn (Select $select): Select => AnimeOptions::configure($select, AnimeOptions::notIn($this->getRelationship()))),
            ])
            ->recordActions([
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
