<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Concerns\FullWidthPage;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\People\PersonResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPerson extends ViewRecord
{
    use FullWidthPage;
    use ShowsLastChange;

    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UpdateProfileDetailsAction::make(),
            EditAction::make(),
        ];
    }
}
