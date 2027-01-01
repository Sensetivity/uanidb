<?php

namespace App\Filament\Resources\Characters\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CharacterForm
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
                    ->validationMessages(['unique' => 'Персонаж із таким MAL ID вже є. Якщо його немає у списку, перевірте видалених.']),
                TextInput::make('name')
                    ->label("Ім'я")
                    ->disabledOn('edit')
                    ->required()
                    ->maxLength(255),
                TextInput::make('japanese_name')
                    ->label("Японське ім'я")
                    ->disabledOn('edit')
                    ->maxLength(255),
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
                            ->directory('character-images')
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
