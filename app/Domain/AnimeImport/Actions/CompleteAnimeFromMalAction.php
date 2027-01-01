<?php

namespace App\Domain\AnimeImport\Actions;

use App\Domain\AnimeImport\Enums\CompletionResultEnum;
use App\Domain\AnimeImport\Exceptions\AdultAnimeException;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Models\Anime;

/**
 * Fills an anime that has only basic data. Its sources for a description are put off:
 * otherwise thousands of new anime would be looked for on other sites at once.
 */
class CompleteAnimeFromMalAction
{
    public function __construct(private readonly ImportAnimeAction $importAnime) {}

    public function handle(Anime $anime): CompletionResultEnum
    {
        $wasDeferred = $anime->sources_deferred;
        $failures = $anime->failed_sync_count;

        // The import itself reports the anime as imported, so the mark has to be there before it.
        Anime::withoutTimestamps(static fn () => $anime->update(['sources_deferred' => true]));

        try {
            $result = $this->importAnime->handle($anime->mal_id, rejectAdult: true)
                ? CompletionResultEnum::Completed
                : CompletionResultEnum::NotFound;
        } catch (AnimeImportServiceException $exception) {
            $result = $exception->getPrevious() instanceof AdultAnimeException ? CompletionResultEnum::Adult : CompletionResultEnum::Failed;
        }

        $anime->refresh();

        if ($result !== CompletionResultEnum::Completed) {
            Anime::withoutTimestamps(static fn () => $anime->update(['sources_deferred' => $wasDeferred]));
        }

        if ($result === CompletionResultEnum::Adult) {
            $anime->update(['rating' => AnimeRatingEnum::Rx]);
        }

        // The import counts only failures of the main page. Without this one the anime would stay first in the queue forever.
        if ($result === CompletionResultEnum::Failed && $anime->failed_sync_count === $failures) {
            $anime->markSyncFailed();
        }

        return $result;
    }
}
