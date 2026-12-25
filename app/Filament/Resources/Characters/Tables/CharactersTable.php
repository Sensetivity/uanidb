<?php

namespace App\Filament\Resources\Characters\Tables;

use App\Enums\CharacterRoleEnum;
use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Actions\UpdateProfileDetailsBulkAction;
use App\Models\Character;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CharactersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('media'))
            ->columns([
                ImageColumn::make('image')
                    ->label('Зображення')
                    ->state(fn (Character $record): ?string => $record->image_display_url)
                    ->width(40)
                    ->height(56)
                    ->defaultImageUrl(null),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->searchable(['name', 'mal_id'])
                    ->sortable(),
                TextColumn::make('japanese_name')
                    ->label("Японське ім'я")
                    ->toggleable(),
                TextColumn::make('deleted_at')
                    ->label('Стан')
                    ->badge()
                    ->formatStateUsing(fn ($state): ?string => $state ? 'Видалено' : null)
                    ->color('danger')
                    ->placeholder('')
                    ->toggleable()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('role')
                    ->label('Роль')
                    ->options(CharacterRoleEnum::class)
                    ->query(
                        fn ($query, array $data) => $data['value']
                        ? $query->whereHas('animes', fn ($q) => $q->where('anime_character.role', $data['value']))
                        : $query
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
                UpdateProfileDetailsAction::make()->iconButton(),
                RestoreAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    UpdateProfileDetailsBulkAction::make(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
