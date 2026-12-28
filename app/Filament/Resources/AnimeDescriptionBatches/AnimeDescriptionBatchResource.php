<?php

namespace App\Filament\Resources\AnimeDescriptionBatches;

use App\Filament\Resources\AnimeDescriptionBatches\Pages\CreateDescriptionBatch;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\ListDescriptionBatches;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\ProcessDescriptionBatch;
use App\Filament\Resources\AnimeDescriptionBatches\Tables\AnimeDescriptionBatchesTable;
use App\Models\AnimeDescriptionBatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class AnimeDescriptionBatchResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;
    protected static ?string $model = AnimeDescriptionBatch::class;
    protected static ?string $modelLabel = 'партія описів';
    protected static string|UnitEnum|null $navigationGroup = 'Контент';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;
    protected static ?string $navigationLabel = 'Описи від ШІ';
    protected static ?int $navigationSort = 2;
    protected static ?string $pluralModelLabel = 'Описи від ШІ';
    protected static ?string $slug = 'ai-descriptions';

    public static function getPages(): array
    {
        return [
            'index' => ListDescriptionBatches::route('/'),
            'create' => CreateDescriptionBatch::route('/create'),
            'process' => ProcessDescriptionBatch::route('/{record}'),
        ];
    }

    public static function table(Table $table): Table
    {
        return AnimeDescriptionBatchesTable::configure($table);
    }
}
