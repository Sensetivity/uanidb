<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Filament\Concerns\RecordsOwnerChange;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StudiosRelationManager extends RelationManager
{
    use RecordsOwnerChange;

    protected static string $relationship = 'studios';
    protected static ?string $title = 'Студії';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Toggle::make('is_main')
                    ->label('Головна'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Назва')
                    ->searchable()
                    ->weight(FontWeight::Bold),
                IconColumn::make('pivot.is_main')
                    ->label('Головна')
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        Toggle::make('is_main')->label('Головна'),
                    ]),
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
