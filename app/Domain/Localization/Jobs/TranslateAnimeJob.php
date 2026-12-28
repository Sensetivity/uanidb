<?php

namespace App\Domain\Localization\Jobs;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportQueueEnum;
use App\Domain\AnimeImport\Jobs\Concerns\TracksImportLog;
use App\Domain\Localization\TranslationService;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class TranslateAnimeJob implements ShouldQueue
{
    use Queueable;
    use TracksImportLog;

    public int $maxExceptions = 2;
    public int $timeout = 600;
    public int $tries = 3;

    public function __construct(
        private readonly int $animeId,
        private readonly bool $withEpisodes = true,
    ) {
        $this->onQueue(ImportQueueEnum::Translations->queue());
    }

    /**
     * @return array<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(TranslationService $translationService): void
    {
        $anime = Anime::query()->find($this->animeId);

        $this->runWithImportLog($anime, function (ImportLog $importLog) use ($translationService): void {
            if (! $anime = $this->resolveAnimeOrSkip($this->animeId, $importLog)) {
                return;
            }

            if ($translationService->translateAnimeSynopsis($anime)) {
                Log::info("TranslateAnimeJob: Synopsis translated for \"{$anime->title}\".");
            } elseif (! $this->withEpisodes && blank($anime->synopsis_uk)) {
                $importLog->markAsFailed('Не вдалося отримати переклад опису.');

                return;
            }

            if ($this->withEpisodes) {
                $episodes = $anime->episodes()
                    ->where(function ($q): void {
                        $q->where(function ($sub): void {
                            $sub->whereNotNull('title_en')
                                ->where('title_en', '!=', '')
                                ->where(function ($s): void {
                                    $s->whereNull('title_uk')->orWhere('title_uk', '');
                                });
                        })->orWhere(function ($sub): void {
                            $sub->whereNotNull('synopsis')
                                ->where('synopsis', '!=', '')
                                ->where(function ($s): void {
                                    $s->whereNull('synopsis_uk')->orWhere('synopsis_uk', '');
                                });
                        });
                    })
                    ->get();

                $episodeCount = $episodes->count();
                Log::info("TranslateAnimeJob: Translating {$episodeCount} episode(s) for \"{$anime->title}\".");

                $translated = 0;
                /** @var \App\Models\Episode $episode */
                foreach ($episodes as $episode) {
                    try {
                        $translationService->translateEpisode($episode);
                        $translated++;
                    } catch (\Exception $e) {
                        Log::warning("TranslateAnimeJob: Failed episode {$episode->number} for \"{$anime->title}\": {$e->getMessage()}");
                    }
                }

                Log::info("TranslateAnimeJob: Episodes done — {$translated}/{$episodeCount} translated.");
            }

            Log::info("TranslateAnimeJob: Completed for '{$anime->title}' (ID: {$anime->id}).");
        });
    }

    protected function jobType(): ImportJobTypeEnum
    {
        return ImportJobTypeEnum::TranslateAnime;
    }
}
