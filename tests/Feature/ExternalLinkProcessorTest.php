<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\ExternalLinkDto;
use App\Domain\AnimeImport\Processors\ExternalLinkProcessor;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalLinkProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_ids_from_the_file_and_from_a_person_survive_an_import(): void
    {
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '1', ExternalIdSourceEnum::File)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '2', ExternalIdSourceEnum::Manual)
            ->withExternalId(AnimeExternalSiteEnum::Kitsu, '3', ExternalIdSourceEnum::File)
            ->create();

        (new ExternalLinkProcessor())->sync($anime, $this->makeDto([
            new ExternalLinkDto('AniDB', 'https://anidb.net/anime/7936'),
        ]));

        $this->assertSame(['1', '2', '3', '7936'], $anime->externalIds()->orderBy('id')->pluck('external_id')->all());
    }

    public function test_manual_link_survives_an_import_and_is_not_repeated(): void
    {
        $anime = Anime::factory()->create();
        $anime->externalLinks()->createMany([
            ['name' => 'Мій сайт', 'url' => 'https://example.com/', 'is_manual' => true],
            ['name' => 'Фансайт', 'url' => 'https://fan.example.com/', 'is_manual' => true],
            ['name' => 'Old', 'url' => 'https://old.example.com/'],
        ]);

        (new ExternalLinkProcessor())->sync($anime, $this->makeDto([
            new ExternalLinkDto(name: 'Official Site', url: 'https://example.com/'),
            new ExternalLinkDto(name: 'Wikipedia', url: 'https://ja.wikipedia.org/wiki/Example'),
        ]));

        $this->assertEquals(['Мій сайт' => true, 'Фансайт' => true, 'Wikipedia' => false], $anime->externalLinks()->pluck('is_manual', 'name')->all());
    }

    public function test_repeated_payload_does_not_duplicate_relations(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::Ann, '6592')->create();
        $anime->externalLinks()->create(['name' => 'Wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Death_Note']);

        $processor = new ExternalLinkProcessor();
        $processor->sync($anime, $this->makeDto([]));
        $this->assertSame(1, $anime->externalLinks()->count());
        $this->assertSame(1, $anime->externalIds()->count());

        $data = $this->makeDto([
            new ExternalLinkDto('New', 'https://example.org/updated'),
            new ExternalLinkDto('ANN', 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592'),
        ]);
        $processor->sync($anime, $data);
        $processor->sync($anime, $data);

        $this->assertSame('New', $anime->externalLinks()->sole()->name);
        $this->assertSame('6592', $anime->externalIds()->sole()->external_id);
    }

    public function test_sync_keeps_an_anidb_id_that_another_anime_has_too(): void
    {
        Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '7936')->create();
        $anime = Anime::factory()->create();

        (new ExternalLinkProcessor())->sync($anime, $this->makeDto([
            new ExternalLinkDto('AniDB', 'https://anidb.net/anime/7936'),
        ]));

        $this->assertSame('7936', $anime->externalIds()->sole()->external_id);
    }

    public function test_sync_preserves_long_encoded_urls_with_the_same_prefix(): void
    {
        $anime = Anime::factory()->create();
        $url = 'https://ja.wikipedia.org/wiki/' . rawurlencode('悪役令嬢レベル99_〜私は裏ボスですが魔王ではありません〜');
        $dto = $this->makeDto([
            new ExternalLinkDto('Wikipedia', $url),
            new ExternalLinkDto('Wikipedia', $url . '#Anime'),
        ]);

        (new ExternalLinkProcessor())->sync($anime, $dto);

        $this->assertSame([$url, $url . '#Anime'], $anime->externalLinks()->orderBy('id')->pluck('url')->all());
    }

    public function test_sync_saves_a_repeated_address_once(): void
    {
        $anime = Anime::factory()->create();

        (new ExternalLinkProcessor())->sync($anime, $this->makeDto([
            new ExternalLinkDto('Official Site', 'https://example.org/anime'),
            new ExternalLinkDto('AniDB', 'https://anidb.net/anime/7936'),
            new ExternalLinkDto('Bilibili', 'https://example.org/anime'),
            new ExternalLinkDto('AniDB', 'https://anidb.net/anime/7936'),
            new ExternalLinkDto('Wikipedia', 'https://en.wikipedia.org/wiki/Anime'),
        ]));

        $this->assertSame(
            ['Official Site' => 'https://example.org/anime', 'Wikipedia' => 'https://en.wikipedia.org/wiki/Anime'],
            $anime->externalLinks()->orderBy('id')->pluck('url', 'name')->all(),
        );
        $this->assertSame('7936', $anime->externalIds()->sole()->external_id);
    }

    public function test_sync_saves_ids_of_known_sites_and_links_of_the_rest(): void
    {
        $anime = Anime::factory()->create();

        (new ExternalLinkProcessor())->sync($anime, $this->makeDto([
            new ExternalLinkDto('AniDB', 'https://anidb.net/perl-bin/animedb.pl?show=anime&aid=4521'),
            new ExternalLinkDto('ANN', 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592'),
            new ExternalLinkDto('Wikipedia', 'https://en.wikipedia.org/wiki/Death_Note'),
        ]));

        $this->assertDatabaseCount('anime_external_ids', 2);
        foreach ([[AnimeExternalSiteEnum::AniDb, '4521'], [AnimeExternalSiteEnum::Ann, '6592']] as [$site, $id]) {
            $this->assertDatabaseHas('anime_external_ids', [
                'anime_id' => $anime->id,
                'site' => $site,
                'external_id' => $id,
                'source' => ExternalIdSourceEnum::Mal,
            ]);
        }
        $this->assertSame(['Wikipedia'], $anime->externalLinks()->pluck('name')->all());
    }

    private function makeDto(array $externalLinks): AnimeFullDto
    {
        $anime = new AnimeDto(
            malId: 1,
            title: 'Test Anime',
            type: AnimeTypeEnum::TV,
            externalLinks: $externalLinks,
        );

        return new AnimeFullDto(anime: $anime);
    }
}
