<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AniDbEpisodesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_only_successful_imports(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '999')->create(['mal_id' => 300]);
        Episode::factory()->count(3)->sequence(
            ['number' => 1],
            ['number' => 2],
            ['number' => 3],
        )->create(['anime_id' => $anime->id]);

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldReceive('getEpisodeUkTitle')
            ->times(3)
            ->andReturn(new EpisodeTitleImportDto('Перший'), null, new EpisodeTitleImportDto('Третій'));

        $this->artisan('anidb:import-episodes', ['malId' => 300])
            ->expectsOutputToContain('Imported 2 episode title(s)')
            ->assertExitCode(0);
    }

    public function test_fails_when_anime_has_no_anidb_id(): void
    {
        Anime::factory()->create(['mal_id' => 200]);

        $this->artisan('anidb:import-episodes', ['malId' => 200])
            ->expectsOutputToContain('no AniDB ID')
            ->assertExitCode(1);
    }

    public function test_fails_when_anime_not_found(): void
    {
        $this->artisan('anidb:import-episodes', ['malId' => 99999])
            ->expectsOutputToContain('not found')
            ->assertExitCode(1);
    }

    public function test_fails_without_mal_id_or_all_flag(): void
    {
        $this->artisan('anidb:import-episodes')
            ->expectsOutputToContain('Provide a malId argument or use --all flag')
            ->assertExitCode(1);
    }

    public function test_imports_all_anime_with_anidb_id(): void
    {
        $anime1 = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '111')->create();
        $anime2 = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '222')->create();
        Anime::factory()->create(); // skipped

        Episode::factory()->create(['anime_id' => $anime1->id]);
        Episode::factory()->create(['anime_id' => $anime2->id]);

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldReceive('getEpisodeUkTitle')
            ->twice()
            ->andReturn(new EpisodeTitleImportDto('Назва'));

        $this->artisan('anidb:import-episodes', ['--all' => true])
            ->expectsOutputToContain('Processed 2 anime')
            ->assertExitCode(0);
    }

    public function test_imports_episode_titles_for_specific_anime(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '555')->create(['mal_id' => 100]);
        Episode::factory()->count(3)->sequence(
            ['number' => 1],
            ['number' => 2],
            ['number' => 3],
        )->create(['anime_id' => $anime->id]);

        $mock = $this->mock(TitleImportProvider::class);
        $mock->shouldReceive('getEpisodeUkTitle')
            ->times(3)
            ->andReturn(new EpisodeTitleImportDto('Назва'));

        $this->artisan('anidb:import-episodes', ['malId' => 100])
            ->expectsOutputToContain('Imported 3 episode title(s)')
            ->assertExitCode(0);
    }

    public function test_imports_titles_from_anidb_for_several_episodes(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5373')->create();
        Episode::factory()->for($anime)->count(2)->sequence(['number' => 1], ['number' => 2])->create(['title_uk' => null]);
        Storage::fake('local')->put('anidb/anime_5373.xml', '<anime><episodes><episode><epno type="1">2</epno><title xml:lang="uk">Другий</title></episode></episodes></anime>');
        Model::preventLazyLoading();

        $this->artisan('anidb:import-episodes', ['malId' => $anime->mal_id])->assertSuccessful();

        $this->assertSame([null, 'Другий'], $anime->episodes()->orderBy('number')->pluck('title_uk')->all());
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        parent::tearDown();
    }
}
