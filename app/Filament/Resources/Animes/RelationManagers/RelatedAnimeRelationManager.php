<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Domain\Catalog\AnimeRelations;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Filament\Concerns\RecordsOwnerChange;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Schemas\RelatedAnimeFields;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class RelatedAnimeRelationManager extends RelationManager
{
    use RecordsOwnerChange;

    protected static string $relationship = 'relatedAnime';
    protected static ?string $title = 'Пов’язані аніме';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->description('Ручні зміни та відв’язування збережуться після імпорту з MAL.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('media')->addSelect([
                'manual_link' => AnimeRelations::overrides($this->owner())
                    ->whereColumn('related_anime_overrides.related_anime_id', 'animes.id')
                    ->select('related_anime_id'),
            ]))
            ->columns([
                ImageColumn::make('poster_url')
                    ->label('Постер')
                    ->imageHeight(64)
                    ->imageWidth(44),
                TextColumn::make('title')
                    ->label('Аніме')
                    ->url(fn (Anime $record): string => AnimeResource::getUrl('view', ['record' => $record]))
                    ->description(fn (Anime $record): string => implode(' · ', array_filter([
                        $record->type->getLabel(), $record->aired_from?->year, "MAL {$record->mal_id}",
                    ])))
                    ->wrap()
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchTitleOrMalId($search))
                    ->sortable(),
                TextColumn::make('relation_type')
                    ->label('Тип зв’язку')
                    ->state(fn (Anime $record): AnimeRelationEnum => AnimeRelationEnum::from($record->getRelation('pivot')->relation_type))
                    ->badge(),
                TextColumn::make('source')
                    ->label('Джерело')
                    ->state(fn (Anime $record): string => $record->getAttribute('manual_link') ? 'Вручну' : 'MAL')
                    ->color(fn (Anime $record): string => $record->getAttribute('manual_link') ? 'warning' : 'gray')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('relation_type')
                    ->label('Тип зв’язку')
                    ->attribute('related_anime.relation_type')
                    ->options(AnimeRelationEnum::class),
            ])
            ->headerActions([$this->linkAction(false)])
            ->recordActions([
                $this->linkAction(true),
                Action::make('unlink')
                    ->label('Відв’язати')
                    ->icon(Heroicon::OutlinedLinkSlash)
                    ->color('danger')
                    ->authorize(fn (): bool => $this->canManage())
                    ->requiresConfirmation()
                    ->modalHeading('Відв’язати аніме?')
                    ->modalDescription('Обидва аніме залишаться в каталозі.')
                    ->schema([
                        Checkbox::make('inverse')
                            ->label('Видалити також відповідний зворотний зв’язок')
                            ->visible(fn (Anime $record): bool => AnimeRelationEnum::from($record->getRelation('pivot')->relation_type)->inverse() !== null)
                            ->default(true),
                    ])
                    ->action(function (Anime $record, array $data, AnimeRelations $relations): void {
                        $relations->remove($this->owner(), $record, $data['inverse'] ?? false);
                        $this->dispatch('refresh-page');
                    }),
            ]);
    }

    private function canManage(): bool
    {
        $owner = $this->owner();

        return ! $this->isReadOnly() && ! $owner->trashed() && AnimeResource::canEdit($owner);
    }

    private function linkAction(bool $editing): Action
    {
        $action = Action::make($editing ? 'change' : 'link')
            ->label($editing ? 'Змінити зв’язок' : 'Додати зв’язок')
            ->icon($editing ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedPlus)
            ->authorize(fn (): bool => $this->canManage())
            ->slideOver()
            ->modalDescription(fn (): string => $this->owner()->title)
            ->modalSubmitActionLabel('Зберегти')
            ->schema(fn (?Anime $record): array => RelatedAnimeFields::make($this->owner(), $editing ? $record : null))
            ->action(function (array $data, ?Anime $record, AnimeRelations $relations) use ($editing): void {
                try {
                    $relations->save(
                        $this->owner(),
                        (int) $data['target'],
                        $data['relation_type'],
                        $data['inverse'] ?? false,
                        $editing ? $record : null,
                    );
                } catch (ValidationException $exception) {
                    $path = $this->getMountedActionSchema()?->getStatePath();
                    throw ValidationException::withMessages(collect($exception->errors())
                        ->mapWithKeys(fn (array $errors, string $field): array => ["{$path}.{$field}" => $errors])->all());
                }
                $this->dispatch('refresh-page');
            });

        if ($editing) {
            $action->fillForm(fn (Anime $record): array => [
                'target' => $record->id,
                'relation_type' => $record->getRelation('pivot')->relation_type,
                'inverse' => true,
            ]);
        }

        return $action;
    }

    private function owner(): Anime
    {
        /** @var Anime $owner */
        $owner = $this->getOwnerRecord();

        return $owner;
    }
}
