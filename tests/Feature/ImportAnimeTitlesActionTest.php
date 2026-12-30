<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\AnimeTitleImportDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImportAnimeTitlesActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_anime_adds_new_title_with_force(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5')->create();
        $anime->titles()->create([
            'title'    => 'Атака Титанів',
            'language' => 'uk',
            'source'   => AnimeTitleTypeEnum::Official,
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')
            ->once()
            ->andReturn([
                new AnimeTitleImportDto('Атака Титанів', AnimeTitleTypeEnum::Official),
                new AnimeTitleImportDto('Атака Гігантів', AnimeTitleTypeEnum::Syn),
            ]);

        $count = (new ImportAnimeTitlesAction($provider))->handle($anime, force: true);

        // 'Атака Титанів' already exists so only 'Атака Гігантів' is created
        $this->assertSame(1, $count);
        $this->assertSame(2, $anime->titles()->where('language', 'uk')->count());
    }

    public function test_import_anime_creates_uk_titles(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5')->create();

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')
            ->once()
            ->andReturn([
                new AnimeTitleImportDto('Атака Титанів', AnimeTitleTypeEnum::Official),
                new AnimeTitleImportDto('Атака Гігантів', AnimeTitleTypeEnum::Syn),
            ]);

        $count = (new ImportAnimeTitlesAction($provider))->handle($anime);

        $this->assertSame(2, $count);

        $this->assertDatabaseHas('anime_titles', [
            'anime_id' => $anime->id,
            'title'    => 'Атака Титанів',
            'language' => 'uk',
            'source'   => AnimeTitleTypeEnum::Official->value,
        ]);

        $this->assertDatabaseHas('anime_titles', [
            'anime_id' => $anime->id,
            'title'    => 'Атака Гігантів',
            'language' => 'uk',
            'source'   => AnimeTitleTypeEnum::Syn->value,
        ]);
    }

    public function test_import_anime_replaces_backticks_with_apostrophes(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5')->create();
        $anime->titles()->create([
            'title'    => 'Полум’я',
            'language' => 'uk',
            'source'   => AnimeTitleTypeEnum::Official,
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')
            ->once()
            ->andReturn([
                new AnimeTitleImportDto('Полум`я', AnimeTitleTypeEnum::Official),
                new AnimeTitleImportDto('Кам`яні війни', AnimeTitleTypeEnum::Syn),
            ]);

        $count = (new ImportAnimeTitlesAction($provider))->handle($anime);

        $this->assertSame(1, $count);
        $this->assertEqualsCanonicalizing(['Полум’я', 'Кам’яні війни'], $anime->titles()->where('language', 'uk')->pluck('title')->all());
    }

    public function test_import_anime_returns_zero_when_provider_has_no_titles(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')
            ->once()
            ->with($anime)
            ->andReturn([]);

        $count = (new ImportAnimeTitlesAction($provider))->handle($anime);

        $this->assertSame(0, $count);
        $this->assertSame(0, $anime->titles()->where('language', 'uk')->count());
    }

    public function test_import_anime_skips_existing_titles_without_force(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5')->create();
        $anime->titles()->create([
            'title'    => 'Атака Титанів',
            'language' => 'uk',
            'source'   => AnimeTitleTypeEnum::Official,
        ]);

        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')
            ->once()
            ->andReturn([
                new AnimeTitleImportDto('Атака Титанів', AnimeTitleTypeEnum::Official),
            ]);

        $count = (new ImportAnimeTitlesAction($provider))->handle($anime, false);

        $this->assertSame(0, $count);
        $this->assertSame(1, $anime->titles()->where('language', 'uk')->count());
    }
}
