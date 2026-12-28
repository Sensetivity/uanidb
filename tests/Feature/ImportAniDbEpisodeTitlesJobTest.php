<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportEpisodeTitleAction;
use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\ImportAniDbEpisodeTitlesJob;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportAniDbEpisodeTitlesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_partial_successes(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 5678]);
        Episode::factory()->count(3)->sequence(
            ['number' => 1],
            ['number' => 2],
            ['number' => 3],
        )->create(['anime_id' => $anime->id]);

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldReceive('getEpisodeUkTitle')
            ->times(3)
            ->andReturn(new EpisodeTitleImportDto('Перший'), null, new EpisodeTitleImportDto('Третій'));

        Log::shouldReceive('info')->zeroOrMoreTimes();

        $job = new ImportAniDbEpisodeTitlesJob($anime->id);
        $job->handle($this->app->make(ImportEpisodeTitleAction::class));

        $this->assertSame(['Перший', null, 'Третій'], $anime->episodes()->pluck('title_uk')->all());
        $this->assertDatabaseHas('import_logs', [
            'anime_id' => $anime->id,
            'status' => ImportStatusEnum::Completed->value,
        ]);
    }

    public function test_handles_anime_with_no_episodes(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 9999]);
        // No episodes created

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldNotReceive('getEpisodeUkTitle');

        $job = new ImportAniDbEpisodeTitlesJob($anime->id);
        $job->handle($this->app->make(ImportEpisodeTitleAction::class));

        $this->assertDatabaseHas('import_logs', [
            'anime_id' => $anime->id,
            'status' => ImportStatusEnum::Completed->value,
        ]);
    }

    public function test_imports_episode_titles(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 1234]);
        Episode::factory()->count(3)->sequence(
            ['number' => 1],
            ['number' => 2],
            ['number' => 3],
        )->create(['anime_id' => $anime->id]);

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldReceive('getEpisodeUkTitle')
            ->times(3)
            ->andReturn(new EpisodeTitleImportDto('Назва'));

        $job = new ImportAniDbEpisodeTitlesJob($anime->id);
        $job->handle($this->app->make(ImportEpisodeTitleAction::class));

        $this->assertDatabaseHas('import_logs', [
            'anime_id' => $anime->id,
            'status' => ImportStatusEnum::Completed->value,
        ]);
    }

    public function test_imports_titles_from_anidb_for_several_episodes(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['anidb_id' => 5373, 'last_synced_at' => $before, 'failed_sync_count' => 2]);
        Episode::factory()->for($anime)->count(2)->sequence(['number' => 1], ['number' => 2])->create(['title_uk' => null]);
        Storage::fake('local')->put('anidb/anime_5373.xml', <<<'XML'
            <anime id="5373"><episodes>
                <episode id="1"><epno type="1">1</epno><title xml:lang="uk">Перший</title></episode>
                <episode id="2"><epno type="1">2</epno><title xml:lang="uk">Другий</title></episode>
            </episodes></anime>
            XML);
        Model::preventLazyLoading();

        (new ImportAniDbEpisodeTitlesJob($anime->id))->handle($this->app->make(ImportEpisodeTitleAction::class));

        $this->assertSame(['Перший', 'Другий'], $anime->episodes()->orderBy('number')->pluck('title_uk')->all());
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }

    public function test_skips_anime_without_anidb_id(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => null]);

        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg) => str_contains($msg, 'no anidb_id'));

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldNotReceive('getEpisodeUkTitle');

        $job = new ImportAniDbEpisodeTitlesJob($anime->id);
        $job->handle($this->app->make(ImportEpisodeTitleAction::class));
    }

    public function test_skips_when_anime_not_found(): void
    {
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg) => str_contains($msg, 'not found'));

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldNotReceive('getEpisodeUkTitle');

        $job = new ImportAniDbEpisodeTitlesJob(99999);
        $job->handle($this->app->make(ImportEpisodeTitleAction::class));
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }
}
