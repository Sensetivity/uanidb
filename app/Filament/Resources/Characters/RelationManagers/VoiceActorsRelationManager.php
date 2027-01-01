<?php

namespace App\Filament\Resources\Characters\RelationManagers;

use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Filament\Concerns\MarksManualRecords;
use App\Filament\Concerns\RecordsOwnerChange;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Filament\Resources\Characters\Schemas\VoiceRoleFields;
use App\Models\Anime;
use App\Models\Person;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VoiceActorsRelationManager extends RelationManager
{
    use MarksManualRecords;
    use RecordsOwnerChange;

    protected static string $relationship = 'voiceActors';
    protected static ?string $title = 'Актори озвучення';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                AnimeOptions::configure(Select::make('anime_id'))
                    ->label('Аніме')
                    ->required(),
                Select::make('language')
                    ->label('Мова')
                    ->options(VoiceLanguageEnum::class)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('media'))
            // One row per role, so detaching removes only that role.
            ->allowDuplicates()
            ->recordTitleAttribute('name')
            ->description('Оновлення з MAL змінює лише записи з джерелом «MAL»: видалені з’являться знову. Додані вами залишаться.')
            ->columns([
                ImageColumn::make('photo')
                    ->label('')
                    ->state(fn (Person $record): ?string => $record->image_display_url)
                    ->height(60)
                    ->width(45)
                    ->circular(false),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->searchable()
                    ->weight(FontWeight::Bold),
                TextColumn::make('pivot.language')
                    ->label('Мова')
                    ->formatStateUsing(fn (string $state): string => VoiceLanguageEnum::labelFor($state))
                    ->badge()
                    ->color(fn (string $state): string|array => VoiceLanguageEnum::colorFor($state)),
                TextColumn::make('anime_title')
                    ->label('Аніме')
                    ->state(function (Person $record): string {
                        static $animeCache = [];

                        $animeId = $record->getRelationValue('pivot')?->getAttribute('anime_id');

                        if ($animeId === null) {
                            return '—';
                        }

                        if (! isset($animeCache[$animeId])) {
                            $animeCache[$animeId] = Anime::query()->find($animeId)->title ?? '—';
                        }

                        return $animeCache[$animeId];
                    }),
                self::originColumn('pivot.is_manual'),
            ])
            ->filters([
                SelectFilter::make('language')
                    ->label('Мова')
                    ->options(function (): array {
                        /** @var \App\Models\Character $owner */
                        $owner = $this->getOwnerRecord();

                        return VoiceLanguageEnum::optionsFor($owner->voiceActors()
                            ->select('character_voice.language')
                            ->distinct()
                            ->pluck('character_voice.language')
                            ->all());
                    })
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $query, string $language): Builder => $query->where('character_voice.language', $language))),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->mutateDataUsing(self::markAsManual(...))
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        ...VoiceRoleFields::make('character_id', 'person_id'),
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
