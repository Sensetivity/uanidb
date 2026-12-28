<?php

namespace App\Filament\Resources\HelpArticles\Schemas;

use App\Domain\Help\Enums\HelpCategoryEnum;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class HelpArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Заголовок')
                    ->required()
                    ->maxLength(255),
                Select::make('category')
                    ->label('Категорія')
                    ->options(HelpCategoryEnum::class)
                    ->required(),
                MarkdownEditor::make('body')
                    ->label('Текст')
                    ->required()
                    ->fileAttachmentsDisk('public')
                    ->fileAttachmentsDirectory('help')
                    ->columnSpanFull(),
                Toggle::make('is_published')
                    ->label('Опубліковано')
                    ->helperText('Чернетку видно у списку, але не серед інших статей категорії.')
                    ->default(true),
            ]);
    }
}
