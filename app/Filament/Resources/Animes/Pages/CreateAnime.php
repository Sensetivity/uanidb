<?php

namespace App\Filament\Resources\Animes\Pages;

use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Resources\Animes\AnimeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAnime extends CreateRecord
{
    use SavesUploadedImage;

    protected static string $resource = AnimeResource::class;

    protected function imageCollection(): string
    {
        return 'main_poster';
    }
}
