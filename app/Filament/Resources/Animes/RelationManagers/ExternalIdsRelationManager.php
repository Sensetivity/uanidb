<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use App\Models\AnimeExternalId;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ExternalIdsRelationManager extends RelationManager
{
    protected static ?string $modelLabel = 'ID';
    protected static ?string $pluralModelLabel = 'ID';
    protected static string $relationship = 'externalIds';
    protected static ?string $title = 'ID на сайтах';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('site')
                    ->label('Сайт')
                    ->options(AnimeExternalSiteEnum::class)
                    ->required(),
                TextInput::make('external_id')
                    ->label('ID')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->regex(fn (Get $get): string => self::site($get) === AnimeExternalSiteEnum::AnimePlanet ? '~^[^/?#\s]+$~' : '~^\d+$~')
                    ->unique(modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                        ->where('anime_id', $this->getOwnerRecord()->getKey())
                        ->where('site', self::site($get)?->value))
                    ->validationMessages([
                        'regex' => 'Вкажіть лише ID, а не всю адресу. Це число, а для Anime-Planet - остання частина адреси.',
                        'unique' => 'Цей ID для цього сайту вже є.',
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('external_id')
            ->description('Імпорт з MAL оновлює лише ID з джерелом «MAL»: видалені з’являться знову. Додані та змінені вами залишаться.')
            ->defaultSort('site')
            ->columns([
                TextColumn::make('site')
                    ->label('Сайт')
                    ->sortable(),
                TextColumn::make('external_id')
                    ->label('ID')
                    ->searchable()
                    ->url(fn (AnimeExternalId $record): string => $record->url())
                    ->openUrlInNewTab()
                    ->color('primary'),
                TextColumn::make('source')
                    ->label('Джерело')
                    ->badge(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Додати ID')
                    ->modalHeading('Додати ID')
                    ->authorize(fn (): bool => $this->canManage())
                    ->mutateDataUsing(self::markAsManual(...)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Змінити ID')
                    ->authorize(fn (): bool => $this->canManage())
                    // The next import replaces MAL IDs, so an edited one gets another source.
                    ->mutateDataUsing(self::markAsManual(...)),
                DeleteAction::make()
                    ->modalHeading('Видалити ID?')
                    ->authorize(fn (): bool => $this->canManage()),
            ]);
    }

    private function canManage(): bool
    {
        /** @var Anime $anime */
        $anime = $this->getOwnerRecord();

        return ! $this->isReadOnly() && ! $anime->trashed() && AnimeResource::canEdit($anime);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function markAsManual(array $data): array
    {
        return [...$data, 'source' => ExternalIdSourceEnum::Manual];
    }

    private static function site(Get $get): ?AnimeExternalSiteEnum
    {
        $site = $get('site');

        return $site instanceof AnimeExternalSiteEnum ? $site : AnimeExternalSiteEnum::tryFrom((int) $site);
    }
}
