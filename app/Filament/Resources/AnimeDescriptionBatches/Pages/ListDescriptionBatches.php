<?php

namespace App\Filament\Resources\AnimeDescriptionBatches\Pages;

use App\Filament\Resources\AnimeDescriptionBatches\AnimeDescriptionBatchResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListDescriptionBatches extends ListRecords
{
    protected static string $resource = AnimeDescriptionBatchResource::class;
    protected ?string $subheading = 'Українські описи за фактами з джерел. Пише Claude Code, перевіряєте й публікуєте ви.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newBatch')
                ->label('Нова партія')
                ->icon(Heroicon::OutlinedPlus)
                ->url(AnimeDescriptionBatchResource::getUrl('create')),
        ];
    }
}
