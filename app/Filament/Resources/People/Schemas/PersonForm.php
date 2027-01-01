<?php

namespace App\Filament\Resources\People\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PersonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('mal_id')
                    ->label('MAL ID')
                    ->disabledOn('edit')
                    ->integer()
                    ->minValue(1)
                    ->unique()
                    ->validationMessages(['unique' => 'Людина з таким MAL ID вже є. Якщо її немає у списку, перевірте видалених.']),
                TextInput::make('name')
                    ->label("Ім'я")
                    ->disabledOn('edit')
                    ->required()
                    ->maxLength(255),
                TextInput::make('japanese_name')
                    ->label("Японське ім'я")
                    ->disabledOn('edit')
                    ->maxLength(255),
                DatePicker::make('birth_date')
                    ->label('Дата народження'),
                Textarea::make('about')
                    ->label('Біографія')
                    ->rows(4)
                    ->columnSpanFull(),
                TextInput::make('source_image_url')
                    ->label('URL джерела зображення')
                    ->url()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Section::make('Зображення')
                    ->schema([
                        FileUpload::make('main_image_upload')
                            ->label('Головне зображення')
                            ->image()
                            ->imageEditor()
                            ->disk('public')
                            ->directory('person-images')
                            ->visibility('public')
                            ->maxSize(5120)
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull(),
            ]);
    }
}
