<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\DownloadAnimeImagesJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Jobs\ImportCharactersStaffJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\AnimeImport\Jobs\ImportVideosJob;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Localization\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Models\ImportLog;
use Filament\Events\ServingFilament;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class ImportAnimeJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatch_failure_does_not_undo_successful_base_sync(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'failed_sync_count' => 2, 'last_synced_at' => null]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()
            ->andReturn(new AnimeDto($anime->mal_id, 'Updated', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING));
        Bus::shouldReceive('chain')->once()->andThrow(new \RuntimeException('Queue unavailable'));

        try {
            (new ImportAnimeJob($anime->mal_id, true))->handle($this->app->make(AnimeImportService::class));
            $this->fail('Expected a dispatch error.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Queue unavailable', $error->getMessage());
        }

        $this->assertSame('Updated', $anime->refresh()->title);
        $this->assertSame(0, $anime->failed_sync_count);
        $this->assertNotNull($anime->last_synced_at);
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
    }

    public function test_failed_refresh_is_counted_and_successful_one_resets_the_counter(): void
    {
        Bus::fake();
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'failed_sync_count' => 0, 'last_synced_at' => null]);
        $provider = Mockery::mock(AnimeDataProvider::class);
        $provider->shouldReceive('getAnime')->once()->andThrow(new \RuntimeException('MAL is down'));
        $provider->shouldReceive('getAnime')->once()->andReturn(new AnimeDto($anime->mal_id, 'New title', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING));
        $this->app->instance(AnimeDataProvider::class, $provider);
        $service = $this->app->make(AnimeImportService::class);

        try {
            (new ImportAnimeJob($anime->mal_id, true))->handle($service);
            $this->fail('The job must rethrow the error.');
        } catch (\App\Domain\AnimeImport\Exceptions\AnimeImportServiceException) {
            $this->assertSame(1, $anime->refresh()->failed_sync_count);
        }

        (new ImportAnimeJob($anime->mal_id, true))->handle($service);

        $anime->refresh();
        $this->assertSame(0, $anime->failed_sync_count);
        $this->assertSame('New title', $anime->title);
        $this->assertNotNull($anime->last_synced_at);
    }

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
        $job->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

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
        $job->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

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
        $job->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

        Bus::assertChained([
            ImportEpisodesJob::class,
            ImportCharactersStaffJob::class,
            ImportVideosJob::class,
            DownloadAnimeImagesJob::class,
            TranslateAnimeJob::class,
        ]);
    }

    public function test_log_of_an_attempt_killed_by_the_worker_is_closed(): void
    {
        Bus::fake();
        $anime = Anime::factory()->recentlySynced()->create();
        $killed = ImportLog::factory()->running()->create(['metadata' => ['job_uuid' => 'uuid-1']]);
        $other = ImportLog::factory()->running()->create(['metadata' => ['job_uuid' => 'uuid-2']]);
        $queueJob = Mockery::mock(Job::class);
        $queueJob->shouldReceive('uuid')->andReturn('uuid-1');

        $job = (new ImportAnimeJob($anime->mal_id))->setJob($queueJob);
        $job->handle($this->app->make(AnimeImportService::class));

        $this->assertSame(ImportStatusEnum::Failed, $killed->refresh()->status);
        $this->assertSame(ImportStatusEnum::Running, $other->refresh()->status);
        $retry = ImportLog::query()->latest('id')->first();
        $this->assertSame(ImportStatusEnum::Completed, $retry->status);
        $this->assertSame('uuid-1', $retry->metadata['job_uuid']);

        $retry->update(['status' => ImportStatusEnum::Running]);
        (new ImportAnimeJob($anime->mal_id))->setJob($queueJob)->failed(new \RuntimeException('Timed out'));
        $this->assertSame('Timed out', $retry->refresh()->error_message);
    }

    public function test_movie_import_skips_episodes_and_keeps_the_rest_of_the_chain(): void
    {
        Bus::fake();
        $movie = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::MOVIE]);

        (new ImportAnimeJob($movie->mal_id))->handle($this->app->make(AnimeImportService::class));

        Bus::assertChained([ImportCharactersStaffJob::class, ImportVideosJob::class, DownloadAnimeImagesJob::class]);
    }

    public function test_queue_retry_delay_exceeds_every_job_timeout(): void
    {
        $files = glob(app_path('Domain/*/Jobs/*Job.php'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $class = 'App\\Domain\\' . basename(dirname($file, 2)) . '\\Jobs\\' . basename($file, '.php');
            $timeout = (new \ReflectionClass($class))->getDefaultProperties()['timeout'] ?? 60;
            $this->assertGreaterThan($timeout, config('queue.connections.redis.retry_after'), $file);
        }
    }

    public function test_skipped_base_import_keeps_sync_state(): void
    {
        Bus::fake();
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'last_synced_at' => $before, 'failed_sync_count' => 2]);
        $this->mock(AnimeDataProvider::class)->shouldNotReceive('getAnime');

        (new ImportAnimeJob($anime->mal_id))->handle($this->app->make(AnimeImportService::class));

        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);
    }

    public function test_worker_updates_the_queued_log_in_place(): void
    {
        Bus::fake()->serializeAndRestore();
        $anime = Anime::factory()->recentlySynced()->create();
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
