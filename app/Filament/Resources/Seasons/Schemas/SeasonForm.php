<?php

namespace App\Filament\Resources\Seasons\Schemas;

use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class SeasonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('year')
                    ->label('Рік')
                    ->numeric()
                    ->required()
                    ->unique(modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('season_of_year', $get('season_of_year')))
                    ->validationMessages(['unique' => 'Такий сезон уже є, можливо, серед видалених.']),
                Select::make('season_of_year')
                    ->label('Пора року')
                    ->options(SeasonOfYearEnum::class)
                    ->required(),
                DatePicker::make('start_date')
                    ->label('Початок'),
                DatePicker::make('end_date')
                    ->label('Кінець'),
            ]);
    }
}
