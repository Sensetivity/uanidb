<?php

namespace App\Filament\Resources\Seasons\RelationManagers;

use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Models\Season;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AnimesRelationManager extends RelationManager
{
    protected static string $relationship = 'animes';
    protected static ?string $title = 'Аніме';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $season = $this->season();

        return [
            'premieres' => Tab::make('Прем’єри')
                ->badge($season->premieres()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('anime_season.is_premiere', true)),
            'continuing' => Tab::make('Продовжують')
                ->badge($season->continuing()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('anime_season.is_premiere', false)),
            'all' => Tab::make('Усі')
                ->badge($season->animes()->count()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'premiereSeasons']))
            ->recordTitleAttribute('title')
            ->columns([
                ImageColumn::make('poster')
                    ->label('Постер')
                    ->state(fn (Anime $record): ?string => $record->poster_url)
                    ->height(80)
                    ->width(56),
                TextColumn::make('title')
                    ->label('Назва')
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchAnyTitle($search))
                    ->sortable()
                    ->weight(FontWeight::Bold)
                    ->limit(50)
                    ->url(fn (Anime $record): string => AnimeResource::getUrl('view', ['record' => $record])),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->sortable(),
                TextColumn::make('premiere')
                    ->label('Прем’єра')
                    ->state(fn (Anime $record): ?string => $record->premiereSeasons->first()?->name)
                    ->placeholder('—'),
            ])
            ->defaultSort('title')
            ->filters([])
            ->headerActions([
                AttachAction::make()
                    ->recordSelect(fn (Select $select): Select => AnimeOptions::configure($select, AnimeOptions::notIn($this->getRelationship())))
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        Toggle::make('premiere')
                            ->label('Прем’єра в цьому сезоні')
                            ->default($this->activeTab === 'premieres'),
                    ])
                    ->after(function (Anime $record, array $data, AnimeSeasonLinker $linker): void {
                        if ($data['premiere'] ?? false) {
                            $linker->setPremiere($record, $this->season());
                        }
                    }),
            ])
            ->recordActions([
                Action::make('makePremiere')
                    ->label('Зробити прем’єрою')
                    ->icon(Heroicon::OutlinedStar)
                    ->visible(fn (Anime $record): bool => ! $this->isReadOnly() && ! $record->premiereSeasons->contains($this->season()))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Anime $record): string => ($premiere = $record->premiereSeasons->first())
                        ? "Зараз прем’єра — {$premiere->name}. Її буде перенесено на {$this->season()->name}."
                        : "Прем’єрою стане {$this->season()->name}.")
                    ->action(fn (Anime $record, AnimeSeasonLinker $linker) => $linker->setPremiere($record, $this->season()))
                    ->successNotificationTitle('Сезон прем’єри змінено'),
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }

    private function season(): Season
    {
        /** @var Season $season */
        $season = $this->getOwnerRecord();

        return $season;
    }
}
