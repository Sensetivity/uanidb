<?php

namespace App\Filament\Resources\Studios\Pages;

use App\Filament\Actions\UpdateProfileDetailsAction;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\Studios\StudioResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditStudio extends EditRecord
{
    use ShowsLastChange;

    protected static string $resource = StudioResource::class;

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
