<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ImportEpisodesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_job_with_queue_flag(): void
    {
        Queue::fake();
        $anime = Anime::factory()->create(['mal_id' => 200, 'type' => AnimeTypeEnum::TV]);

        $this->artisan('import:episodes', ['malId' => 200, '--queue' => true])
            ->expectsOutputToContain('Dispatched')
            ->assertExitCode(0);

        Queue::assertPushed(ImportEpisodesJob::class);
    }

    public function test_fails_gracefully_on_service_exception(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 300, 'type' => AnimeTypeEnum::TV]);

        $mock = Mockery::mock(AnimeImportService::class);
        $mock->shouldReceive('importEpisodes')
            ->once()
            ->andThrow(new \Exception('API error'));
        $this->app->instance(AnimeImportService::class, $mock);

        $this->artisan('import:episodes', ['malId' => 300])
            ->expectsOutputToContain('Import failed')
            ->assertExitCode(1);
    }

    public function test_fails_when_anime_not_found(): void
    {
        $this->artisan('import:episodes', ['malId' => 99999])
            ->expectsOutputToContain('not found')
            ->assertExitCode(1);
    }

    public function test_imports_episodes_for_existing_anime(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 100, 'type' => AnimeTypeEnum::TV]);

        $mock = Mockery::mock(AnimeImportService::class);
        $mock->shouldReceive('importEpisodes')
            ->once()
            ->with(Mockery::on(fn ($a) => $a->id === $anime->id));
        $this->app->instance(AnimeImportService::class, $mock);

        $this->artisan('import:episodes', ['malId' => 100])
            ->expectsOutputToContain('Successfully imported')
            ->assertExitCode(0);
    }

    public function test_skips_episode_import_for_movies(): void
    {
        Queue::fake([ImportEpisodesJob::class]);
        $movie = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);

        $this->artisan('import:episodes', ['malId' => $movie->mal_id, '--queue' => true])
            ->expectsOutputToContain('Skipping')->assertSuccessful();

        Queue::assertNotPushed(ImportEpisodesJob::class);
    }
}
