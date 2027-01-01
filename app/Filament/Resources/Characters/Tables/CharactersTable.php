<?php

namespace App\Filament\Resources\Characters\Tables;

use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Actions\UpdateProfileDetailsBulkAction;
use App\Filament\Concerns\HasLastChangeColumn;
use App\Filament\Concerns\HasProfileDetailsFilters;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Models\Character;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CharactersTable
{
    use HasLastChangeColumn;
    use HasProfileDetailsFilters;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with([
                'media',
                // The main role has the lowest value, so it comes first.
                'animes' => fn ($animes) => $animes->select('animes.id', 'animes.title')
                    ->orderByPivot('role')->orderBy('animes.id'),
                'voiceActors' => fn ($people) => $people->select('people.id', 'people.name')
                    ->wherePivot('language', 'Japanese'),
            ]))
            ->columns([
                ImageColumn::make('image')
                    ->label('Зображення')
                    ->state(fn (Character $record): ?string => $record->image_display_url)
                    ->width(40)
                    ->height(56)
                    ->defaultImageUrl(null),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->description(fn (Character $record): ?string => $record->japanese_name)
                    ->searchable(['name', 'japanese_name', 'mal_id'])
                    ->sortable(),
                TextColumn::make('anime_title')
                    ->label('Аніме')
                    ->state(fn (Character $record): ?string => $record->animes->first()?->title)
                    ->description(fn (Character $record): ?string => $record->animes->count() > 1
                        ? '+' . ($record->animes->count() - 1)
                        : null)
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('role')
                    ->label('Роль')
                    ->state(fn (Character $record): ?CharacterRoleEnum => CharacterRoleEnum::tryFrom(
                        (int) $record->animes->first()?->getRelationValue('pivot')->getAttribute('role'),
                    ))
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('seiyuu')
                    ->label('Сейю (яп.)')
                    ->state(fn (Character $record): array => $record->voiceActors->pluck('name')->unique()->values()->all())
                    ->listWithLineBreaks()
                    ->limitList(2)
                    ->placeholder('—')
                    ->toggleable(),
                IconColumn::make('has_about')
                    ->label('Біографія')
                    ->state(fn (Character $record): bool => filled($record->about))
                    ->boolean()
                    ->toggleable(),
                self::lastChangeColumn(),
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
                AnimeOptions::configureFilter(SelectFilter::make('animes')->relationship('animes', 'title'))
                    ->label('Аніме'),
                ...self::profileDetailsFilters(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton()->tooltip('Переглянути'),
                EditAction::make()->iconButton()->tooltip('Редагувати'),
                UpdateProfileDetailsAction::make()->iconButton(),
                RestoreAction::make()->iconButton()->tooltip('Відновити'),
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
