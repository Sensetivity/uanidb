<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Domain\Catalog\Enums\PersonJobPosition;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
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
            // One row per role, so detaching removes only that role.
            ->allowDuplicates()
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
                TextColumn::make('pivot.role')
                    ->label('Роль')
                    ->formatStateUsing(fn (string $state): string => PersonJobPosition::labelFor($state))
                    ->tooltip(fn (?string $state): ?string => $state === null ? null : PersonJobPosition::descriptionFor($state))
                    ->badge()
                    ->color(fn (string $state): string|array => PersonJobPosition::fromMal($state)?->getColor() ?? 'gray'),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge(),
            ])
            ->filters([])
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
