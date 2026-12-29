<?php

namespace App\Filament\Resources\Animes\Pages;

use App\Domain\Catalog\AnimeRelations;
use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateAnime extends CreateRecord
{
    use SavesUploadedImage;

    protected ?bool $hasDatabaseTransactions = true;
    protected static string $resource = AnimeResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Anime
    {
        $links = Arr::pull($data, 'links', []);
        /** @var Anime $anime */
        $anime = parent::handleRecordCreation($data);
        $relations = app(AnimeRelations::class);
        foreach ($links as $link) {
            $relations->save($anime, (int) $link['target'], $link['relation_type'], $link['inverse'] ?? false);
        }

        return $anime;
    }

    protected function imageCollection(): string
    {
        return 'main_poster';
    }
}
