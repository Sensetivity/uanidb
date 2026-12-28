<?php

namespace App\Filament\Resources\Seasons\Pages;

use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Filament\Resources\Seasons\SeasonResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSeasons extends ListRecords
{
    protected static string $resource = SeasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshSeasons')
                ->label('Оновити сезони')
                ->tooltip('Позначає поточний сезон і додає до нього аніме, що ще виходять')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(function (AnimeSeasonLinker $linker): void {
                    $result = $linker->refresh();

                    Notification::make()
                        ->title("Поточний сезон: {$result['current']}")
                        ->body("Додано зв’язків: {$result['links']}")
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
