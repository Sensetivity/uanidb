<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class ImportSeasonalCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_page_limit_stops_before_the_next_page(): void
    {
        config(['services.anime_import.rate_limit_delay' => 0]);
        $provider = $this->mock(AnimeDataProvider::class);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 1)
            ->andReturn([new AnimeDto(42, 'Test', AnimeTypeEnum::TV)]);
        Anime::factory()->recentlySynced()->create(['mal_id' => 42, 'type' => AnimeTypeEnum::TV]);

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter', '--pages' => 1])
            ->expectsOutputToContain('Successfully imported 1 anime')
            ->assertSuccessful();
    }

    public function test_fails_gracefully_on_exception(): void
    {
        $mock = Mockery::mock(AnimeImportService::class);
        $mock->shouldReceive('importSeasonalAnime')
            ->andThrow(new \Exception('API timeout'));
        $this->app->instance(AnimeImportService::class, $mock);

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter'])
            ->expectsOutputToContain('Import failed')
            ->assertExitCode(1);
    }

    public function test_failure_is_reported_after_processing_later_titles(): void
    {
        config(['services.anime_import.rate_limit_delay' => 0]);
        $provider = $this->mock(AnimeDataProvider::class);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 1)->andReturn([
            new AnimeDto(123, 'Missing', AnimeTypeEnum::TV),
            new AnimeDto(456, 'Available', AnimeTypeEnum::TV),
        ]);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 2)->andReturn([]);
        $provider->shouldReceive('getAnime')->once()->with(123)->andThrow(new AnimeDataProviderException('Timeout'));
        $available = Anime::factory()->recentlySynced()->create(['mal_id' => 456, 'type' => AnimeTypeEnum::TV]);

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter'])
            ->expectsOutputToContain('Failed MAL IDs: 123')
            ->assertFailed();

        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->where('mal_id', 123)->sole()->status);
        $this->assertSame(2024, $available->seasons()->sole()->year);
    }

    public function test_imports_seasonal_anime(): void
    {
        $anime1 = Anime::factory()->recentlySynced()->create();
        $anime2 = Anime::factory()->recentlySynced()->create();

        $mock = Mockery::mock(AnimeImportService::class);
        $mock->shouldReceive('importSeasonalAnime')
            ->once()
            ->with(2024, 'winter', null, false)
            ->andReturn([$anime1, $anime2]);
        $this->app->instance(AnimeImportService::class, $mock);

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter'])
            ->expectsOutputToContain('Successfully imported 2 anime')
            ->assertExitCode(0);
    }

    public function test_listed_season_is_the_premiere_of_a_new_anime_that_started_days_before_it(): void
    {
        $this->travelTo('2026-10-05');
        $provider = $this->mock(AnimeDataProvider::class);
        config(['services.anime_import.rate_limit_delay' => 0]);
        $dto = new AnimeDto(77, 'Early ONA', AnimeTypeEnum::ONA, status: AnimeStatusEnum::AIRING, airedFrom: Carbon::parse('2026-09-30'));
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2026, 'fall', 1)->andReturn([$dto]);
        $provider->shouldReceive('getAnime')->once()->with(77)->andReturn($dto);
        foreach (['getAnimeEpisodes', 'getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos'] as $method) {
            $provider->shouldReceive($method)->once()->andReturn([]);
        }

        $this->artisan('import:seasonal', ['year' => 2026, 'season' => 'fall', '--pages' => 1])->assertSuccessful();

        $anime = Anime::query()->where('mal_id', 77)->sole();
        $this->assertSame('Осінь 2026', $anime->premiereSeasons()->sole()->name);
        $this->assertSame(1, $anime->seasons()->count());
    }

    public function test_passes_force_and_pages_options(): void
    {
        $mock = Mockery::mock(AnimeImportService::class);
        $mock->shouldReceive('importSeasonalAnime')
            ->once()
            ->with(2025, 'spring', 3, true)
            ->andReturn([]);
        $this->app->instance(AnimeImportService::class, $mock);

        $this->artisan('import:seasonal', [
            'year' => 2025,
            'season' => 'spring',
            '--pages' => 3,
            '--force' => true,
        ])->assertExitCode(0);
    }

    public function test_processes_each_page_before_fetching_the_next_and_keeps_import_logs(): void
    {
        config(['services.anime_import.rate_limit_delay' => 0]);
        $provider = $this->mock(AnimeDataProvider::class);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 1)
            ->andReturn([new AnimeDto(1, 'First', AnimeTypeEnum::TV)]);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 2)
            ->andReturnUsing(function (): array {
                $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);

                return [new AnimeDto(1, 'First', AnimeTypeEnum::TV), new AnimeDto(2, 'Second', AnimeTypeEnum::MOVIE)];
            });
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 3)->andReturn([]);
        $first = Anime::factory()->recentlySynced()->create(['mal_id' => 1, 'type' => AnimeTypeEnum::TV]);
        $previous = Season::factory()->create(['year' => 2023, 'season_of_year' => SeasonOfYearEnum::Fall]);
        $first->seasons()->attach($previous);
        Anime::factory()->recentlySynced()->create(['mal_id' => 2, 'type' => AnimeTypeEnum::MOVIE]);

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter'])
            ->expectsOutputToContain('Successfully imported 2 anime')
            ->assertSuccessful();

        $this->assertSame(2, ImportLog::query()->where('status', ImportStatusEnum::Completed)->count());
        $this->assertSame(2, $first->seasons()->count());
        $this->assertEqualsCanonicalizing([1, 2], Season::findByYearAndSlug('2024', 'winter')->animes()->pluck('mal_id')->all());
        $this->assertContains('import:seasonal', config('telescope.ignore_commands'));
    }

    public function test_refresh_preserves_season_membership_beyond_the_premiere(): void
    {
        $this->travelTo('2024-02-01');
        config(['services.anime_import.rate_limit_delay' => 0]);
        $provider = $this->mock(AnimeDataProvider::class);
        $anime = Anime::factory()->recentlySynced()->create(['mal_id' => 21, 'type' => AnimeTypeEnum::TV]);
        $anime->seasons()->attach(Season::factory()->create(['year' => 2023, 'season_of_year' => SeasonOfYearEnum::Fall]));
        $dto = new AnimeDto(21, 'Continuing', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING, season: 'fall', year: 1999);
        $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', 1)->andReturn([$dto]);
        $provider->shouldReceive('getAnime')->twice()->with(21)->andReturn($dto);
        foreach (['getAnimeEpisodes', 'getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos'] as $method) {
            $provider->shouldReceive($method)->once()->andReturn([]);
        }

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter', '--force' => true, '--pages' => 1])
            ->assertSuccessful();
        $this->app->make(AnimeImportService::class)->importBaseAnimeByMalId(21, true);

        $this->assertEqualsCanonicalizing([1999, 2023, 2024], $anime->seasons()->pluck('year')->all());
    }

    public function test_repeated_season_page_stops_without_reimport(): void
    {
        config(['services.anime_import.rate_limit_delay' => 0]);
        $items = [new AnimeDto(42, 'First', AnimeTypeEnum::TV), new AnimeDto(43, 'Second', AnimeTypeEnum::TV)];
        $provider = $this->mock(AnimeDataProvider::class);
        foreach ($items as $item) {
            Anime::factory()->recentlySynced()->create(['mal_id' => $item->malId, 'type' => AnimeTypeEnum::TV]);
        }
        foreach ([1, 2] as $page) {
            $provider->shouldReceive('getSeasonalAnime')->once()->with(2024, 'winter', $page)->andReturn($items);
        }

        $this->artisan('import:seasonal', ['year' => 2024, 'season' => 'winter'])
            ->expectsOutputToContain('Season page 2 repeated')
            ->assertFailed();

        $this->assertSame([42, 43], ImportLog::query()->orderBy('id')->pluck('mal_id')->all());
    }
}
