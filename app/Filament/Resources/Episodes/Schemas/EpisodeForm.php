<?php

namespace App\Filament\Resources\Episodes\Schemas;

use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Models\Builders\AnimeBuilder;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;

class EpisodeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                AnimeOptions::configure(
                    Select::make('anime_id')->relationship('anime', 'title')->searchable(),
                    static fn (AnimeBuilder $query): AnimeBuilder => $query->acceptingEpisodes(),
                )
                    ->label('Аніме')
                    ->required(),
                ...self::fields(),
            ]);
    }

    /**
     * Everything except the anime, which is already known on the anime's own page.
     *
     * @return list<Field>
     */
    public static function fields(): array
    {
        return [
            TextInput::make('number')
                ->label('Номер')
                ->integer()
                ->minValue(0)
                ->required()
                ->unique(modifyRuleUsing: static fn (Unique $rule, Get $get, Component $livewire): Unique => $rule->where(
                    'anime_id',
                    $livewire instanceof RelationManager ? $livewire->getOwnerRecord()->getKey() : $get('anime_id'),
                ))
                ->validationMessages(['unique' => 'У цього аніме вже є епізод із таким номером, можливо, серед видалених.']),
            Select::make('type')
                ->label('Тип')
                ->options(EpisodeTypeEnum::class)
                ->required(),
            TextInput::make('mal_id')
                ->label('MAL ID')
                ->disabledOn('edit')
                ->integer()
                ->minValue(0),
            TextInput::make('title_uk')
                ->label('Назва (UK)')
                ->maxLength(500),
            TextInput::make('title')
                ->label('Назва (ромадзі)')
                ->disabledOn('edit')
                ->helperText(static fn (string $operation): ?string => $operation === 'create' ? 'Якщо ромадзі невідома, впишіть англійську назву.' : null)
                ->required()
                ->maxLength(500),
            TextInput::make('title_en')
                ->label('Назва (EN)')
                ->disabledOn('edit')
                ->maxLength(500),
            TextInput::make('title_ja')
                ->label('Назва (JA)')
                ->disabledOn('edit')
                ->maxLength(500),
            DatePicker::make('aired')
                ->label('Дата виходу'),
            TextInput::make('duration')
                ->label('Тривалість')
                ->integer()
                ->minValue(1)
                ->suffix('хв'),
            TextInput::make('rating')
                ->label('Оцінка MAL')
                ->suffix('з 5')
                ->disabled()
                ->hiddenOn('create'),
            Textarea::make('synopsis_uk')
                ->label('Опис (українською)')
                ->rows(4)
                ->columnSpanFull(),
            Textarea::make('synopsis')
                ->label('Опис')
                ->rows(4)
                ->columnSpanFull(),
        ];
    }
}
