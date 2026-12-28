<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\ImportAniDbTitlesJob;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ImportAniDbTitlesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_titles_for_anime_with_anidb_id(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['anidb_id' => 1234, 'last_synced_at' => $before, 'failed_sync_count' => 2]);

        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldReceive('handle')
            ->once()
            ->with(Mockery::on(fn ($a) => $a->id === $anime->id), false)
            ->andReturn(5);
        $this->app->instance(ImportAnimeTitlesAction::class, $mock);

        $job = new ImportAniDbTitlesJob($anime->id);
        $job->handle($mock);
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);

        $this->assertDatabaseHas('import_logs', [
            'anime_id' => $anime->id,
            'status' => ImportStatusEnum::Completed->value,
        ]);
    }

    public function test_passes_force_flag_to_action(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 5678]);

        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldReceive('handle')
            ->once()
            ->with(Mockery::any(), true)
            ->andReturn(2);
        $this->app->instance(ImportAnimeTitlesAction::class, $mock);

        $job = new ImportAniDbTitlesJob($anime->id, true);
        $job->handle($mock);
    }

    public function test_skips_anime_without_anidb_id(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => null]);

        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg) => str_contains($msg, 'no anidb_id'));

        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldNotReceive('handle');
        $this->app->instance(ImportAnimeTitlesAction::class, $mock);

        $job = new ImportAniDbTitlesJob($anime->id);
        $job->handle($mock);
    }

    public function test_skips_when_anime_not_found(): void
    {
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg) => str_contains($msg, 'not found'));

        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldNotReceive('handle');

        $job = new ImportAniDbTitlesJob(99999);
        $job->handle($mock);
    }
}
