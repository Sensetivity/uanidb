<?php

namespace App\Filament\Resources\Characters\Pages;

use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Resources\Characters\CharacterResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCharacter extends CreateRecord
{
    use SavesUploadedImage;

    protected static string $resource = CharacterResource::class;
}
