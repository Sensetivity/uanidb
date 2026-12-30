<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Domain\Catalog\Enums\AnimeTitleLanguageEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\PrimaryTitle;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use App\Models\AnimeTitle;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class TitlesRelationManager extends RelationManager
{
    protected static ?string $modelLabel = 'назву';
    protected static ?string $pluralModelLabel = 'назви';
    protected static string $relationship = 'titles';
    protected static ?string $title = 'Назви';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Назва')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->unique(modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('anime_id', $this->getOwnerRecord()->getKey()))
                    ->validationMessages(['unique' => 'Така назва вже є. Великі й малі літери, а також «г» і «ґ» вважаються однаковими.'])
                    ->columnSpanFull(),
                Select::make('language')
                    ->label('Мова')
                    ->options(AnimeTitleLanguageEnum::options())
                    ->default(AnimeTitleLanguageEnum::Ukrainian->toIsoCode())
                    ->required(),
                Select::make('source')
                    ->label('Тип')
                    ->options(AnimeTitleTypeEnum::editableOptions())
                    ->default(AnimeTitleTypeEnum::Syn)
                    ->helperText('Якщо головну назву не вибрано, береться українська за типом: вручну, офіційна, основна, синонім, скорочення.')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->description('Імпорт з MAL оновлює лише назви типу «MAL»: змінені чи видалені з’являться знову. Додані та змінені вами залишаться.')
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw("language = 'uk' desc")->orderBy('language')->orderBy('id'))
            ->columns([
                TextColumn::make('title')
                    ->label('Назва')
                    ->wrap()
                    ->description(fn (AnimeTitle $record): ?string => $record->is_primary ? 'Головна' : null)
                    ->searchable(),
                TextColumn::make('language')
                    ->label('Мова')
                    ->formatStateUsing(fn (string $state): string => AnimeTitleLanguageEnum::options()[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('source')
                    ->label('Тип')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('language')
                    ->label('Мова')
                    ->options(AnimeTitleLanguageEnum::options()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Додати назву')
                    ->modalHeading('Додати назву')
                    ->authorize(fn (): bool => $this->canManage()),
            ])
            ->recordActions([
                Action::make('makePrimary')
                    ->label('Зробити головною')
                    ->icon(Heroicon::OutlinedStar)
                    ->authorize(fn (): bool => $this->canManage())
                    ->visible(fn (AnimeTitle $record): bool => $record->language === 'uk' && ! $record->is_primary)
                    ->action(fn (AnimeTitle $record, PrimaryTitle $primaryTitle) => $primaryTitle->mark($record)),
                Action::make('clearPrimary')
                    ->label('Зняти позначку')
                    ->icon(Heroicon::Star)
                    ->authorize(fn (): bool => $this->canManage())
                    ->visible(fn (AnimeTitle $record): bool => $record->is_primary)
                    ->action(fn (AnimeTitle $record, PrimaryTitle $primaryTitle) => $primaryTitle->clear($record)),
                EditAction::make()
                    ->modalHeading('Змінити назву')
                    ->authorize(fn (): bool => $this->canManage())
                    // The next import replaces MAL titles, so an edited one gets another type.
                    ->mutateRecordDataUsing(fn (array $data, AnimeTitle $record): array => $record->source === AnimeTitleTypeEnum::Jikan
                        ? [...$data, 'source' => AnimeTitleTypeEnum::Syn]
                        : $data),
                DeleteAction::make()
                    ->modalHeading('Видалити назву?')
                    ->authorize(fn (): bool => $this->canManage()),
            ]);
    }

    private function canManage(): bool
    {
        /** @var Anime $anime */
        $anime = $this->getOwnerRecord();

        return ! $this->isReadOnly() && ! $anime->trashed() && AnimeResource::canEdit($anime);
    }
}
