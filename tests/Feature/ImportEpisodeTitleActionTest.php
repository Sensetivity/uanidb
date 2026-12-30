<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportEpisodeTitleAction;
use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImportEpisodeTitleActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_episode_imports_uk_title(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $episode = Episode::factory()->create([
            'anime_id' => $anime->id,
            'number'   => 1,
            'title_uk' => null,
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getEpisodeUkTitle')
            ->once()
            ->with($episode)
            ->andReturn(new EpisodeTitleImportDto('Астероїдний блюз'));

        $result = (new ImportEpisodeTitleAction($provider))->handle($episode);

        $this->assertTrue($result);
        $this->assertSame('Астероїдний блюз', $episode->fresh()->title_uk);
    }

    public function test_import_episode_reimports_with_force(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $episode = Episode::factory()->create([
            'anime_id' => $anime->id,
            'number'   => 1,
            'title_uk' => 'Старий переклад',
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getEpisodeUkTitle')
            ->once()
            ->andReturn(new EpisodeTitleImportDto('Новий переклад'));

        $result = (new ImportEpisodeTitleAction($provider))->handle($episode, force: true);

        $this->assertTrue($result);
        $this->assertSame('Новий переклад', $episode->fresh()->title_uk);
    }

    public function test_import_episode_returns_false_when_provider_returns_null(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $episode = Episode::factory()->create([
            'anime_id' => $anime->id,
            'number'   => 1,
            'title_uk' => null,
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getEpisodeUkTitle')
            ->once()
            ->andReturnNull();

        $result = (new ImportEpisodeTitleAction($provider))->handle($episode);

        $this->assertFalse($result);
        $this->assertNull($episode->fresh()->title_uk);
    }

    public function test_import_episode_skips_when_title_uk_already_set(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $episode = Episode::factory()->create([
            'anime_id' => $anime->id,
            'number'   => 1,
            'title_uk' => 'Вже є переклад',
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldNotReceive('getEpisodeUkTitle');

        $result = (new ImportEpisodeTitleAction($provider))->handle($episode, force: false);

        $this->assertFalse($result);
    }
}
