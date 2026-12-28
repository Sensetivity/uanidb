<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use App\Models\Episode;
use App\Models\ImportLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImportEpisodesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_incomplete_episode_refresh_keeps_local_data_and_rethrows(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'failed_sync_count' => 2]);
        $episode = Episode::factory()->for($anime)->create(['number' => 101, 'title_uk' => 'Перший']);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnimeEpisodes')->once()
            ->andThrow(new AnimeDataProviderException('Incomplete episode list'));

        try {
            (new ImportEpisodesJob($anime->id))->handle($this->app->make(AnimeImportService::class));
            $this->fail('Expected the queue to receive the error.');
        } catch (AnimeImportServiceException $error) {
            $this->assertInstanceOf(AnimeDataProviderException::class, $error->getPrevious());
        }

        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $this->assertSame('Перший', $episode->refresh()->title_uk);
        $this->assertSame(2, $anime->refresh()->failed_sync_count);
    }

    public function test_job_imports_episodes_for_existing_anime(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['mal_id' => 10, 'type' => AnimeTypeEnum::TV, 'last_synced_at' => $before, 'failed_sync_count' => 2]);

        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $mockProvider->shouldReceive('getAnimeEpisodes')
            ->once()
            ->with(10)
            ->andReturn([
                new EpisodeDto(malId: 1, number: 1, title: 'Episode 1'),
                new EpisodeDto(malId: 2, number: 2, title: 'Episode 2'),
            ]);

        $job = new ImportEpisodesJob($anime->id);
        $job->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

        $this->assertEquals(2, $anime->episodes()->count());
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }

    public function test_job_preserves_manual_episode_data_on_reimport(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $episode = Episode::factory()->for($anime)->create(['number' => 1, 'title_uk' => 'Перший', 'duration' => 24]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnimeEpisodes')->once()
            ->andReturn([new EpisodeDto(malId: 1, number: 1, title: 'Episode 1')]);

        (new ImportEpisodesJob($anime->id))->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

        $this->assertSame('Перший', $episode->refresh()->title_uk);
        $this->assertSame(24, $episode->duration);
    }

    public function test_job_skips_when_anime_not_found(): void
    {
        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $mockProvider->shouldNotReceive('getAnimeEpisodes');

        $job = new ImportEpisodesJob(999);
        $job->handle($this->app->make(\App\Domain\AnimeImport\AnimeImportService::class));

        $this->assertTrue(true);
    }
}
