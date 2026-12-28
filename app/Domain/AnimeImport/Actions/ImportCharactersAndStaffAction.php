<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\PartialAnimeData;
use App\Domain\AnimeImport\Processors\CharacterProcessor;
use App\Domain\AnimeImport\Processors\StaffProcessor;
use App\Models\Anime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportCharactersAndStaffAction
{
    public function __construct(
        private readonly AnimeDataProvider $apiClient,
        private readonly CharacterProcessor $characterProcessor,
        private readonly StaffProcessor $staffProcessor,
    ) {}

    public function handle(Anime $anime): void
    {
        try {
            $characters = $this->apiClient->getAnimeCharacters($anime->mal_id);

            $staff = $this->apiClient->getAnimeStaff($anime->mal_id);

            $fullDto = PartialAnimeData::forExisting($anime, characters: $characters, staff: $staff);

            DB::transaction(function () use ($anime, $fullDto): void {
                $this->characterProcessor->sync($anime, $fullDto);
                $this->staffProcessor->sync($anime, $fullDto);
            });

            Log::info("Imported characters and staff for anime: {$anime->title} (ID: {$anime->id})");
        } catch (Throwable $e) {
            throw AnimeImportServiceException::wrap("Failed to import characters/staff for anime {$anime->mal_id}", $e);
        }
    }
}
