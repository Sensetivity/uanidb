<?php

namespace Tests\Feature;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Dto\AnimeDto;
use App\Enums\AnimeStatusEnum;
use App\Enums\AnimeTypeEnum;
use App\Enums\ImportSourceEnum;
use App\Enums\ImportStatusEnum;
use App\Jobs\DownloadAnimeImagesJob;
use App\Jobs\ImportAnimeJob;
use App\Jobs\ImportCharactersStaffJob;
use App\Jobs\ImportEpisodesJob;
use App\Jobs\ImportVideosJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Services\AnimeImport\AnimeImportService;
use Filament\Events\ServingFilament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class ImportAnimeJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_always_includes_image_download_in_chain(): void
    {
        ServingFilament::dispatch();
        Bus::fake([ImportEpisodesJob::class, ImportCharactersStaffJob::class, ImportVideosJob::class, DownloadAnimeImagesJob::class]);

        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $animeDto = new AnimeDto(
            malId: 1,
            title: 'Test Anime',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
        );

        $mockProvider->shouldReceive('getAnime')->once()->andReturn($animeDto);
        $mockProvider->shouldNotReceive('getAnimeEpisodes');
        $mockProvider->shouldNotReceive('getAnimeCharacters');
        $mockProvider->shouldNotReceive('getAnimeStaff');
        $mockProvider->shouldNotReceive('getAnimeVideos');

        $job = new ImportAnimeJob(1);
        $job->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        $this->assertSame(ImportSourceEnum::Admin, ImportLog::query()->sole()->source());

        Bus::assertChained([
            ImportEpisodesJob::class,
            ImportCharactersStaffJob::class,
            ImportVideosJob::class,
            DownloadAnimeImagesJob::class,
        ]);
    }

    public function test_job_does_not_dispatch_chain_when_anime_not_found(): void
    {
        Bus::fake();

        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $mockProvider->shouldReceive('getAnime')->once()->with(999)->andReturnNull();

        $job = new ImportAnimeJob(999);
        $job->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        Bus::assertNothingDispatched();
        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Failed, $log->status);
        $this->assertStringContainsString('999', $log->error_message);
    }

    public function test_job_includes_translate_when_flag_set(): void
    {
        Bus::fake([ImportEpisodesJob::class, ImportCharactersStaffJob::class, ImportVideosJob::class, DownloadAnimeImagesJob::class, TranslateAnimeJob::class]);

        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $animeDto = new AnimeDto(
            malId: 2,
            title: 'Test Anime 2',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
        );

        $mockProvider->shouldReceive('getAnime')->once()->andReturn($animeDto);

        $job = new ImportAnimeJob(2, false, true);
        $job->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        Bus::assertChained([
            ImportEpisodesJob::class,
            ImportCharactersStaffJob::class,
            ImportVideosJob::class,
            DownloadAnimeImagesJob::class,
            TranslateAnimeJob::class,
        ]);
    }

    public function test_movie_import_skips_episodes_and_keeps_the_rest_of_the_chain(): void
    {
        Bus::fake();
        $movie = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);

        (new ImportAnimeJob($movie->mal_id))->handle($this->app->make(AnimeImportService::class));

        Bus::assertChained([ImportCharactersStaffJob::class, ImportVideosJob::class, DownloadAnimeImagesJob::class]);
    }

    public function test_worker_updates_the_queued_log_in_place(): void
    {
        Bus::fake()->serializeAndRestore();
        $anime = Anime::factory()->create();
        (new ImportAnimeJob($anime->mal_id))->dispatchTracked($anime->mal_id);
        $queued = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Pending, $queued->status);

        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $job->handle($this->app->make(AnimeImportService::class));

        $log = ImportLog::query()->sole();
        $this->assertSame($queued->id, $log->id);
        $this->assertSame($anime->id, $log->anime_id);
        $this->assertSame(ImportStatusEnum::Completed, $log->status);
    }
}
