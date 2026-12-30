<?php

namespace Tests\Feature;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Domain\Catalog\ExternalIds\ExternalIdWriter;
use App\Models\Anime;
use App\Models\AnimeExternalId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalIdWriterTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_better_source_replaces_a_weaker_one_and_never_the_reverse(): void
    {
        $anime = Anime::factory()->create();
        $writer = new ExternalIdWriter();

        $writer->add($anime, AnimeExternalSiteEnum::AniDb, '23', ExternalIdSourceEnum::File);
        $writer->add($anime, AnimeExternalSiteEnum::AniDb, '23', ExternalIdSourceEnum::Mal);
        $this->assertSame(ExternalIdSourceEnum::Mal, $anime->externalIds()->sole()->source);

        $writer->add($anime, AnimeExternalSiteEnum::AniDb, '23', ExternalIdSourceEnum::Manual);
        $writer->add($anime, AnimeExternalSiteEnum::AniDb, '23', ExternalIdSourceEnum::File);
        $this->assertSame(ExternalIdSourceEnum::Manual, $anime->externalIds()->sole()->source);
    }

    public function test_adding_the_same_id_again_creates_nothing(): void
    {
        $anime = Anime::factory()->create();
        $writer = new ExternalIdWriter();

        $this->assertTrue($writer->add($anime, AnimeExternalSiteEnum::Kitsu, '1', ExternalIdSourceEnum::File));
        $this->assertFalse($writer->add($anime, AnimeExternalSiteEnum::Kitsu, '1', ExternalIdSourceEnum::File));

        $this->assertSame(1, $anime->externalIds()->count());
    }

    public function test_an_anidb_id_shared_with_another_anime_is_not_importable(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        $this->assertSame(23, $anime->importableAniDbId());

        $other = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        $this->assertNull($anime->fresh()->importableAniDbId());

        $other->delete();
        $this->assertSame(23, $anime->fresh()->importableAniDbId());
    }

    public function test_mal_replaces_only_its_own_ids_of_the_sites_it_lists(): void
    {
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '1', ExternalIdSourceEnum::Mal)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '2', ExternalIdSourceEnum::Manual)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '3', ExternalIdSourceEnum::File)
            ->withExternalId(AnimeExternalSiteEnum::Ann, '4', ExternalIdSourceEnum::Mal)
            ->create();

        (new ExternalIdWriter())->replaceFromMal($anime, [['site' => AnimeExternalSiteEnum::AniDb, 'id' => '9']]);

        $this->assertSame(['2', '3', '4', '9'], $anime->externalIds()->orderBy('external_id')->pluck('external_id')->all());
    }

    public function test_the_main_id_comes_from_the_best_source_and_then_from_the_oldest_row(): void
    {
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '1', ExternalIdSourceEnum::File)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '2', ExternalIdSourceEnum::Mal)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '3', ExternalIdSourceEnum::Mal)
            ->create();

        $this->assertSame('2', $anime->mainExternalId(AnimeExternalSiteEnum::AniDb)?->external_id);
        $this->assertNull($anime->mainExternalId(AnimeExternalSiteEnum::Kitsu));

        AnimeExternalId::query()->where('external_id', '3')->update(['source' => ExternalIdSourceEnum::Manual]);
        $this->assertSame('3', $anime->fresh()->mainExternalId(AnimeExternalSiteEnum::AniDb)?->external_id);
    }

    public function test_the_same_number_on_another_site_does_not_make_an_anidb_id_shared(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        Anime::factory()->withExternalId(AnimeExternalSiteEnum::Kitsu, '23')->create();

        $this->assertSame(23, $anime->importableAniDbId());
    }
}
