<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\UkrainianTitle;
use App\Models\Anime;
use App\Models\AnimeTitle;
use Illuminate\Support\Facades\Log;

class ImportAnimeTitlesAction
{
    public function __construct(
        private readonly TitleImportProvider $provider,
    ) {}

    /**
     * Import Ukrainian anime titles from the provider.
     * Skips titles that already exist (same title text) unless $force is true.
     *
     * @return int Number of titles imported
     */
    public function handle(Anime $anime, bool $force = false): int
    {
        $titles = $this->provider->getAnimeUkTitles($anime);

        if (empty($titles)) {
            return 0;
        }

        $existingTitles = $anime->titles()
            ->where('language', 'uk')
            ->pluck('title')
            ->all();

        $imported = 0;

        foreach ($titles as $dto) {
            $title = UkrainianTitle::normalize($dto->title);
            if (!$force && in_array($title, $existingTitles, true)) {
                continue;
            }

            $record = AnimeTitle::query()->firstOrCreate(
                ['anime_id' => $anime->id, 'title' => $title],
                ['language' => 'uk', 'source' => $dto->source],
            );

            if ($record->wasRecentlyCreated) {
                $existingTitles[] = $title;
                $imported++;
            }
        }

        if ($imported > 0) {
            Log::info("Imported {$imported} Ukrainian title(s) for anime: {$anime->title} (ID: {$anime->id})");
        }

        return $imported;
    }
}
