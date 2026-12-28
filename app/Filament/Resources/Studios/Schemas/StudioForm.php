<?php

namespace App\Filament\Resources\Studios\Schemas;

use App\Domain\Catalog\Enums\DatePrecisionEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StudioForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Назва')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name_japanese')
                    ->label('Японська назва')
                    ->maxLength(255),
                DatePicker::make('established_at')
                    ->label('Дата заснування'),
                Select::make('established_precision')
                    ->label('Що відомо про дату')
                    ->options(DatePrecisionEnum::class)
                    ->placeholder('День, місяць і рік'),
                TextInput::make('mal_id')
                    ->label('MAL ID')
                    ->numeric(),
                Textarea::make('about')
                    ->label('Опис')
                    ->rows(4)
                    ->columnSpanFull(),
                TextInput::make('source_logo_url')
                    ->label('URL джерела логотипу')
                    ->url()
                    ->maxLength(500),
                TextInput::make('website')
                    ->label('Вебсайт')
                    ->url()
                    ->maxLength(500),
            ]);
    }
}
