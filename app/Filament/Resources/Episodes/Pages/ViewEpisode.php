<?php

namespace App\Filament\Resources\Episodes\Pages;

use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Concerns\FullWidthPage;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\Episodes\EpisodeResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewEpisode extends ViewRecord
{
    use FullWidthPage;
    use ShowsLastChange;

    protected static string $resource = EpisodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UpdateProfileDetailsAction::make(),
            EditAction::make(),
        ];
    }
}
