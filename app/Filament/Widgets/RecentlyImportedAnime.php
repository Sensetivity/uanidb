<?php

namespace App\Filament\Widgets;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentlyImportedAnime extends TableWidget
{
    protected int|string|array $columnSpan = 'full';
    protected static ?string $heading = 'Нещодавно додані аніме';
    protected static ?int $sort = 7;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Anime::query()
                    ->withoutPlaceholders()
                    ->latest()
                    ->limit(10)
            )
            ->columns([
                TextColumn::make('title')
                    ->label('Назва')
                    ->limit(50)
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchAnyTitle($search))
                    ->url(fn (Anime $record): string => AnimeResource::getUrl('view', ['record' => $record])),
                TextColumn::make('type')
                    ->label('Тип')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge(),
                TextColumn::make('mal_id')
                    ->label('MAL ID'),
                TextColumn::make('created_at')
                    ->label('Додано')
                    ->since(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Тип')
                    ->options(AnimeTypeEnum::class),
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(AnimeStatusEnum::class),
            ])
            ->paginated(false);
    }
}
