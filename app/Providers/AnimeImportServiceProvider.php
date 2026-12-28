<?php

namespace App\Providers;

use App\Domain\AnimeImport\Actions\FillMissingAnimeDataAction;
use App\Domain\AnimeImport\Actions\ImportAnimeBatchAction;
use App\Domain\AnimeImport\Actions\ImportBaseAnimeAction;
use App\Domain\AnimeImport\Actions\ImportSeasonalAnimeAction;
use App\Domain\AnimeImport\Actions\ImportTopAnimeAction;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\AnimeWriter;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Processors\CharacterProcessor;
use App\Domain\AnimeImport\Processors\CompanyProcessor;
use App\Domain\AnimeImport\Processors\EpisodeProcessor;
use App\Domain\AnimeImport\Processors\ExternalLinkProcessor;
use App\Domain\AnimeImport\Processors\PromotionVideoProcessor;
use App\Domain\AnimeImport\Processors\RelatedAnimeProcessor;
use App\Domain\AnimeImport\Processors\SeasonProcessor;
use App\Domain\AnimeImport\Processors\StaffProcessor;
use App\Domain\AnimeImport\Processors\TaxonomyProcessor;
use App\Domain\AnimeImport\Processors\TitleProcessor;
use App\Domain\Sync\Contracts\PriorityCalculator;
use App\Domain\Sync\SyncPriorityCalculator;
use App\Integrations\AniDb\AniDbTitleImportProvider;
use App\Integrations\Jikan\CachedMalClient;
use App\Integrations\Jikan\JikanAnimeDataProvider;
use App\Models\Genre;
use App\Models\Theme;
use Filament\Events\ServingFilament;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Jikan\MyAnimeList\MalClient;
use Symfony\Component\HttpClient\HttpClient;

class AnimeImportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(ServingFilament::class, static function (): void {
            Context::addHidden('import_origin', ['source' => ImportSourceEnum::Admin->value]);
        });

        Event::listen(CommandStarting::class, static function (CommandStarting $event): void {
            if (str_starts_with($event->command ?? '', 'import:') || $event->command === 'anime:sync') {
                Context::addHidden('import_origin', [
                    'source' => ImportSourceEnum::Console->value,
                    'command' => $event->command,
                ]);
            }
        });

        Event::listen(CommandFinished::class, static function (CommandFinished $event): void {
            if ((Context::getHidden('import_origin')['command'] ?? null) === $event->command) {
                Context::forgetHidden('import_origin');
            }
        });
    }

    public function register(): void
    {
        $this->app->bind(PriorityCalculator::class, SyncPriorityCalculator::class);

        $this->app->singleton(MalClient::class, static fn (): MalClient => new CachedMalClient(
            HttpClient::create(['timeout' => 8, 'max_duration' => 12]),
        ));
        $this->app->bind(AnimeDataProvider::class, JikanAnimeDataProvider::class);

        $this->app->bind(TitleImportProvider::class, static fn (): TitleImportProvider => new AniDbTitleImportProvider(
            client: (string) config('services.anidb.client', ''),
            clientVer: (string) config('services.anidb.client_ver', '1'),
        ));

        $this->app->singleton(AnimeImportService::class);
        $this->app->when([ImportAnimeBatchAction::class, ImportSeasonalAnimeAction::class, ImportTopAnimeAction::class])
            ->needs('$rateLimitDelay')
            ->giveConfig('services.anime_import.rate_limit_delay', 2);

        $genres = new TaxonomyProcessor('genres', Genre::class, 'genres');
        $this->app->when(FillMissingAnimeDataAction::class)
            ->needs(TaxonomyProcessor::class)
            ->give(static fn (): TaxonomyProcessor => $genres);

        $this->app->bind(ImportBaseAnimeAction::class, static fn ($app): ImportBaseAnimeAction => new ImportBaseAnimeAction(
            apiClient: $app->make(AnimeDataProvider::class),
            writer: $app->make(AnimeWriter::class),
            baseProcessors: [
                new TitleProcessor(),
                $genres,
                new TaxonomyProcessor('themes', Theme::class, 'themes'),
                new CompanyProcessor(),
                new SeasonProcessor(),
                new RelatedAnimeProcessor(),
                new ExternalLinkProcessor(),
            ],
            detailProcessors: [
                $app->make(EpisodeProcessor::class),
                $app->make(CharacterProcessor::class),
                $app->make(StaffProcessor::class),
                $app->make(PromotionVideoProcessor::class),
            ],
        ));
    }
}
