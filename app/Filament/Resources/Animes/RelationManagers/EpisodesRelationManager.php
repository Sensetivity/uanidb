<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Filament\Concerns\RecordsOwnerChange;
use App\Filament\Resources\Episodes\Schemas\EpisodeForm;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EpisodesRelationManager extends RelationManager
{
    use RecordsOwnerChange;

    protected static string $relationship = 'episodes';
    protected static ?string $title = 'Епізоди';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(EpisodeForm::fields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Назва')
                    ->limit(40)
                    ->searchable()
                    ->description(fn ($record): ?string => $record->title_uk),
                TextColumn::make('aired')
                    ->label('Дата виходу')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('rating')
                    ->label('Оцінка')
                    ->tooltip('Оцінка глядачів MAL від 1 до 5')
                    ->numeric(decimalPlaces: 1)
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
