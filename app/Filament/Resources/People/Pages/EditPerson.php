<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\People\PersonResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPerson extends EditRecord
{
    use SavesUploadedImage;
    use ShowsLastChange;

    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UpdateProfileDetailsAction::make()->onEditPage(),
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
