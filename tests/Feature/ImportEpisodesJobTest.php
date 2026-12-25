<?php

namespace Tests\Feature;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Dto\EpisodeDto;
use App\Enums\AnimeTypeEnum;
use App\Jobs\ImportEpisodesJob;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImportEpisodesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_imports_episodes_for_existing_anime(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 10, 'type' => AnimeTypeEnum::TV]);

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
        $job->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        $this->assertEquals(2, $anime->episodes()->count());
    }

    public function test_job_preserves_manual_episode_data_on_reimport(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $episode = Episode::factory()->for($anime)->create(['number' => 1, 'title_uk' => 'Перший', 'duration' => 24]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnimeEpisodes')->once()
            ->andReturn([new EpisodeDto(malId: 1, number: 1, title: 'Episode 1')]);

        (new ImportEpisodesJob($anime->id))->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        $this->assertSame('Перший', $episode->refresh()->title_uk);
        $this->assertSame(24, $episode->duration);
    }

    public function test_job_skips_when_anime_not_found(): void
    {
        $mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $mockProvider);

        $mockProvider->shouldNotReceive('getAnimeEpisodes');

        $job = new ImportEpisodesJob(999);
        $job->handle($this->app->make(\App\Services\AnimeImport\AnimeImportService::class));

        $this->assertTrue(true);
    }
}
