<?php

namespace App\Filament\Resources\Episodes\Pages;

use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\Episodes\EpisodeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditEpisode extends EditRecord
{
    use ShowsLastChange;

    protected static string $resource = EpisodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UpdateProfileDetailsAction::make()->onEditPage(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
