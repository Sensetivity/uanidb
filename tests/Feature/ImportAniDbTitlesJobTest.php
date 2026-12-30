<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\ImportAniDbTitlesJob;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Models\Anime;
use App\Models\ImportLog;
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
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1234')->create(['last_synced_at' => $before, 'failed_sync_count' => 2]);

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
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5678')->create();

        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldReceive('handle')
            ->once()
            ->with(Mockery::any(), true)
            ->andReturn(2);
        $this->app->instance(ImportAnimeTitlesAction::class, $mock);

        $job = new ImportAniDbTitlesJob($anime->id, true);
        $job->handle($mock);
    }

    public function test_reports_an_anidb_id_shared_by_several_anime(): void
    {
        [$anime] = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->count(2)->create();
        $mock = Mockery::mock(ImportAnimeTitlesAction::class);
        $mock->shouldNotReceive('handle');

        (new ImportAniDbTitlesJob($anime->id))->handle($mock);

        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Failed, $log->status);
        $this->assertSame('AniDB ID спільний для кількох аніме.', $log->error_message);
    }

    public function test_skips_anime_without_anidb_id(): void
    {
        $anime = Anime::factory()->create();

        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg) => str_contains($msg, 'no AniDB ID'));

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
