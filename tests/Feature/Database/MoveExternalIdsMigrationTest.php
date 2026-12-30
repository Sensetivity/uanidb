<?php

namespace Tests\Feature\Database;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Models\Anime;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoveExternalIdsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_anidb_id_without_a_link_is_moved_too(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 23]);
        $deleted = Anime::factory()->create(['anidb_id' => 24]);
        $deleted->delete();

        $this->migration()->up();

        $this->assertSame('23', $anime->externalIds()->sole()->external_id);
        $this->assertSame('24', $deleted->externalIds()->sole()->external_id);
    }

    public function test_down_returns_the_links(): void
    {
        $anime = Anime::factory()->create();
        $anime->externalLinks()->create(['name' => 'ANN', 'url' => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592']);
        $migration = $this->migration();
        $migration->up();

        $migration->down();

        $link = $anime->externalLinks()->sole();
        $this->assertSame(['ANN', 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592'], [$link->name, $link->url]);
        $this->assertSame(0, $anime->externalIds()->count());
    }

    public function test_known_sites_become_ids_and_other_links_stay(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 4563]);
        $anime->externalLinks()->createMany([
            ['name' => 'AniDB', 'url' => 'https://anidb.net/perl-bin/animedb.pl?show=anime&aid=4563'],
            ['name' => 'ANN', 'url' => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592'],
            ['name' => 'ANN', 'url' => 'https://www.animenewsnetwork.com/encyclopedia/people.php?id=1'],
            ['name' => 'Wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Death_Note'],
        ]);

        $this->migration()->up();

        $this->assertSame(
            [[AnimeExternalSiteEnum::AniDb, '4563', ExternalIdSourceEnum::Mal], [AnimeExternalSiteEnum::Ann, '6592', ExternalIdSourceEnum::Mal]],
            $anime->externalIds()->orderBy('site')->get()->map(fn ($id): array => [$id->site, $id->external_id, $id->source])->all(),
        );
        $this->assertSame(
            ['https://www.animenewsnetwork.com/encyclopedia/people.php?id=1', 'https://en.wikipedia.org/wiki/Death_Note'],
            $anime->externalLinks()->orderBy('id')->pluck('url')->all(),
        );
        $this->assertEquals(4563, $anime->fresh()->anidb_id);
    }

    private function migration(): Migration
    {
        return require collect(glob(database_path('migrations/*_move_known_sites_to_anime_external_ids.php')))->sole();
    }
}
