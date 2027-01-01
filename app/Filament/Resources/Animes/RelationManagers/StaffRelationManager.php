<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Domain\Catalog\Enums\PersonJobPosition;
use App\Filament\Concerns\ManagesAnimeRecords;
use App\Filament\Concerns\MarksManualRecords;
use App\Filament\Concerns\RecordsOwnerChange;
use App\Filament\Resources\People\Schemas\StaffRoleField;
use App\Models\Anime;
use App\Models\Person;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaffRelationManager extends RelationManager
{
    use ManagesAnimeRecords;
    use MarksManualRecords;
    use RecordsOwnerChange;

    protected static ?string $modelLabel = 'людину';
    protected static ?string $pluralModelLabel = 'персонал';
    protected static string $relationship = 'people';
    protected static ?string $title = 'Персонал';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('media'))
            // One row per role, so detaching removes only that role.
            ->allowDuplicates()
            ->recordTitleAttribute('name')
            ->description('Оновлення з MAL змінює лише записи з джерелом «MAL»: видалені з’являться знову. Додані вами залишаться.')
            ->columns([
                ImageColumn::make('photo')
                    ->label('')
                    ->state(fn (Person $record): ?string => $record->image_display_url)
                    ->height(60)
                    ->width(42),
                TextColumn::make('name')
                    ->label("Ім'я")
                    ->searchable()
                    ->weight(FontWeight::Bold)
                    ->description(fn (Person $record): ?string => $record->japanese_name),
                TextColumn::make('pivot.role')
                    ->label('Роль')
                    ->formatStateUsing(fn (string $state): string => PersonJobPosition::labelFor($state))
                    ->tooltip(fn (?string $state): ?string => $state === null ? null : PersonJobPosition::descriptionFor($state))
                    ->badge()
                    ->color(fn (string $state): string|array => PersonJobPosition::fromMal($state)?->getColor() ?? 'gray'),
                self::originColumn('pivot.is_manual'),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Роль')
                    ->options(function (): array {
                        /** @var Anime $anime */
                        $anime = $this->getOwnerRecord();

                        return PersonJobPosition::optionsFor($anime->people()->distinct()->pluck('anime_person.role')->all());
                    })
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $query, string $role): Builder => $query->where('anime_person.role', $role))),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Додати людину')
                    ->modalHeading('Додати людину')
                    ->authorize(fn (): bool => $this->canManage())
                    ->mutateDataUsing(self::markAsManual(...))
                    ->recordSelectSearchColumns(['name', 'japanese_name'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        StaffRoleField::make('anime_id', 'person_id'),
                    ]),
            ])
            ->recordActions([
                DetachAction::make()
                    ->authorize(fn (): bool => $this->canManage()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make()
                        ->authorize(fn (): bool => $this->canManage()),
                ]),
            ]);
    }
}
