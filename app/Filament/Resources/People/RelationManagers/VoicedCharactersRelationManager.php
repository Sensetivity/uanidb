<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Models\Anime;
use App\Models\Character;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VoicedCharactersRelationManager extends RelationManager
{
    protected static string $relationship = 'voicedCharacters';
    protected static ?string $title = 'Озвучені персонажі';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('media')->addSelect([
                'anime_title' => Anime::query()->select('title')->whereColumn('animes.id', 'character_voice.anime_id'),
            ]))
            // One row per role, so detaching removes only that role.
            ->allowDuplicates()
            ->recordTitleAttribute('name')
            ->columns([
                ImageColumn::make('image')
                    ->label('')
                    ->state(fn (Character $record): ?string => $record->image_display_url)
                    ->height(60)
                    ->width(45),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->searchable()
                    ->weight(FontWeight::Bold),
                TextColumn::make('anime_title')
                    ->label('Аніме')
                    ->limit(50)
                    ->placeholder('—'),
                TextColumn::make('pivot.language')
                    ->label('Мова')
                    ->formatStateUsing(fn (string $state): string => VoiceLanguageEnum::labelFor($state))
                    ->badge()
                    ->color(fn (string $state): string|array => VoiceLanguageEnum::colorFor($state)),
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
