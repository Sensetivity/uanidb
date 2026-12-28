<?php

namespace App\Filament\Resources\HelpArticles\Tables;

use App\Domain\Help\Enums\HelpCategoryEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class HelpArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Заголовок')
                    ->weight(FontWeight::Medium)
                    ->searchable(['title', 'body'])
                    ->wrap(),
                TextColumn::make('is_published')
                    ->label('Стан')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Опубліковано' : 'Чернетка')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('updated_at')
                    ->label('Оновлено')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->defaultGroup(Group::make('category')->label('Категорія')->titlePrefixedWithLabel(false))
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                SelectFilter::make('category')
                    ->label('Категорія')
                    ->options(HelpCategoryEnum::class),
                TernaryFilter::make('is_published')
                    ->label('Опубліковано'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip('Редагувати'),
                RestoreAction::make()->iconButton()->tooltip('Відновити'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
