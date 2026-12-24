<?php

namespace App\Providers;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Contracts\Services\Sync\PriorityCalculator;
use App\Models\Genre;
use App\Models\Theme;
use App\Services\AnimeApi\CachedMalClient;
use App\Services\AnimeApi\JikanAnimeDataProvider;
use App\Services\AnimeImport\AnimeImportService;
use App\Services\AnimeImport\Processors\CharacterProcessor;
use App\Services\AnimeImport\Processors\CompanyProcessor;
use App\Services\AnimeImport\Processors\EpisodeProcessor;
use App\Services\AnimeImport\Processors\ExternalLinkProcessor;
use App\Services\AnimeImport\Processors\PromotionVideoProcessor;
use App\Services\AnimeImport\Processors\RelatedAnimeProcessor;
use App\Services\AnimeImport\Processors\SeasonProcessor;
use App\Services\AnimeImport\Processors\StaffProcessor;
use App\Services\AnimeImport\Processors\TaxonomyProcessor;
use App\Services\AnimeImport\Processors\TitleProcessor;
use App\Services\Sync\SyncPriorityCalculator;
use Illuminate\Support\ServiceProvider;
use Jikan\MyAnimeList\MalClient;
use Symfony\Component\HttpClient\HttpClient;

class AnimeImportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PriorityCalculator::class, SyncPriorityCalculator::class);

        $this->app->singleton(MalClient::class, static fn (): MalClient => new CachedMalClient(
            HttpClient::create(['timeout' => 8, 'max_duration' => 12]),
        ));
        $this->app->bind(AnimeDataProvider::class, JikanAnimeDataProvider::class);

        $this->app->singleton(AnimeImportService::class, function ($app) {
            $apiClient = $app->make(AnimeDataProvider::class);

            $baseProcessors = [
                new TitleProcessor(),
                new TaxonomyProcessor('genres', Genre::class, 'genres'),
                new TaxonomyProcessor('themes', Theme::class, 'themes'),
                new CompanyProcessor(),
                new SeasonProcessor(),
                new RelatedAnimeProcessor(),
                new ExternalLinkProcessor(),
            ];

            $detailProcessors = [
                new EpisodeProcessor(),
                new CharacterProcessor(),
                new StaffProcessor(),
                new PromotionVideoProcessor(),
            ];

            return new AnimeImportService(
                apiClient: $apiClient,
                processors: array_merge($baseProcessors, $detailProcessors),
                rateLimitDelay: (int) config('services.anime_import.rate_limit_delay', 2),
                baseProcessors: $baseProcessors,
            );
        });
    }
}
