<?php

namespace App\Filament\Resources\People\Tables;

use App\Domain\Catalog\Enums\PersonJobPosition;
use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Actions\UpdateProfileDetailsBulkAction;
use App\Filament\Concerns\HasLastChangeColumn;
use App\Filament\Concerns\HasProfileDetailsFilters;
use App\Models\Person;
use Collator;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PeopleTable
{
    use HasLastChangeColumn;
    use HasProfileDetailsFilters;

    private const string SEIYUU = 'Сейю';
    private const string VOICE_ACTOR = 'Актор озвучення';

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with([
                'media',
                'animes' => fn ($animes) => $animes->select('animes.id')->orderByPivot('id'),
                'voicedCharacters' => fn ($characters) => $characters->select('characters.id'),
            ]))
            ->columns([
                ImageColumn::make('image')
                    ->label('Зображення')
                    ->state(fn (Person $record): ?string => $record->image_display_url)
                    ->width(40)
                    ->height(56)
                    ->defaultImageUrl(null),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->description(fn (Person $record): ?string => $record->japanese_name)
                    ->searchable(['name', 'japanese_name', 'mal_id'])
                    ->sortable(),
                TextColumn::make('roles')
                    ->label('Ролі')
                    ->state(fn (Person $record): array => $record->animes->pluck('pivot.role')
                        ->when(self::voiceRole($record), fn (Collection $roles, string $voiceRole) => $roles->prepend($voiceRole))
                        ->unique()->values()->all())
                    ->formatStateUsing(fn (string $state): string => PersonJobPosition::labelFor($state))
                    ->tooltip(fn (?string $state): ?string => self::roleDescription($state))
                    ->badge()
                    ->color(fn (string $state): string|array => match ($state) {
                        self::SEIYUU, self::VOICE_ACTOR => 'purple',
                        default => PersonJobPosition::fromMal($state)?->getColor() ?? 'gray',
                    })
                    ->limitList(3)
                    ->placeholder('—'),
                TextColumn::make('anime_total')
                    ->label('Аніме')
                    ->state(fn (Person $record): int => $record->animes->pluck('id')
                        ->concat($record->voicedCharacters->pluck('pivot.anime_id'))
                        ->unique()->count())
                    ->alignCenter(),
                TextColumn::make('character_total')
                    ->label('Персонажі')
                    ->state(fn (Person $record): int => $record->voicedCharacters->unique('id')->count())
                    ->alignCenter(),
                TextColumn::make('birth_date')
                    ->label('Дата народження')
                    ->date()
                    ->sortable(),
                IconColumn::make('has_about')
                    ->label('Біографія')
                    ->state(fn (Person $record): bool => filled($record->about))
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
                SelectFilter::make('voice_language')
                    ->label('Мова озвучення')
                    ->options(fn (): array => VoiceLanguageEnum::optionsFor(DB::table('character_voice')->distinct()->pluck('language')->all()))
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $language) => $q->whereIn('people.id', DB::table('character_voice')->select('person_id')->where('language', $language)),
                    )),
                SelectFilter::make('staff_role')
                    ->label('Роль у команді')
                    ->options(self::staffRoleOptions(...))
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $role) => $q->whereIn('people.id', DB::table('anime_person')->select('person_id')->where('role', $role)),
                    )),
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

    private static function roleDescription(?string $role): ?string
    {
        return match ($role) {
            null => null,
            self::SEIYUU => 'Озвучує персонажів японською.',
            self::VOICE_ACTOR => 'Озвучує персонажів іншими мовами.',
            default => PersonJobPosition::descriptionFor($role),
        };
    }

    /** @return array<string, string> Ukrainian names keyed by the stored MAL role */
    private static function staffRoleOptions(): array
    {
        $options = DB::table('anime_person')->distinct()->pluck('role', 'role')->map(PersonJobPosition::labelFor(...))->all();
        (new Collator('uk_UA'))->asort($options);

        return $options;
    }

    /**
     * Only Japanese voice actors are called seiyuu.
     */
    private static function voiceRole(Person $person): ?string
    {
        return match (true) {
            $person->voicedCharacters->isEmpty() => null,
            $person->voicedCharacters->contains('pivot.language', VoiceLanguageEnum::Japanese->value) => self::SEIYUU,
            default => self::VOICE_ACTOR,
        };
    }
}
