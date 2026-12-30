<?php

namespace Tests\Unit;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnimeExternalSiteEnumTest extends TestCase
{
    /** @return array<string, array{string, AnimeExternalSiteEnum, string}> */
    public static function animeUrls(): array
    {
        return [
            'AniDB' => ['https://anidb.net/anime/10143', AnimeExternalSiteEnum::AniDb, '10143'],
            'AniDB, old address' => ['https://anidb.net/perl-bin/animedb.pl?show=anime&aid=10143', AnimeExternalSiteEnum::AniDb, '10143'],
            'AniList' => ['https://anilist.co/anime/142051', AnimeExternalSiteEnum::AniList, '142051'],
            'ANN' => ['https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592', AnimeExternalSiteEnum::Ann, '6592'],
            'ANN without www' => ['https://animenewsnetwork.com/encyclopedia/anime.php?id=6592', AnimeExternalSiteEnum::Ann, '6592'],
            'Kitsu' => ['https://kitsu.app/anime/47450', AnimeExternalSiteEnum::Kitsu, '47450'],
            'Kitsu, old address' => ['https://kitsu.io/anime/47450', AnimeExternalSiteEnum::Kitsu, '47450'],
            'aniSearch' => ['https://anisearch.com/anime/9010', AnimeExternalSiteEnum::AniSearch, '9010'],
            'LiveChart' => ['https://livechart.me/anime/11017', AnimeExternalSiteEnum::LiveChart, '11017'],
            'Simkl' => ['https://simkl.com/anime/48858', AnimeExternalSiteEnum::Simkl, '48858'],
            'Anime-Planet' => ['https://anime-planet.com/anime/raise-a-suilen-nvade-show', AnimeExternalSiteEnum::AnimePlanet, 'raise-a-suilen-nvade-show'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function otherUrls(): array
    {
        return [
            'AnimeCountdown is not kept' => ['https://animecountdown.com/48858'],
            'Wikipedia' => ['https://en.wikipedia.org/wiki/Death_Note'],
            'a person on ANN' => ['https://www.animenewsnetwork.com/encyclopedia/people.php?id=1'],
            'a script' => ['javascript:alert(1)'],
            'another host with a known name inside' => ['https://example.org/?u=https://anidb.net/anime/1'],
            'nothing' => [''],
        ];
    }

    public function test_every_built_url_leads_back_to_the_same_id(): void
    {
        foreach (AnimeExternalSiteEnum::cases() as $site) {
            $this->assertSame(['site' => $site, 'id' => '42'], AnimeExternalSiteEnum::match($site->url('42')), $site->name);
        }

        $this->assertSame('https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592', AnimeExternalSiteEnum::Ann->url('6592'));
    }

    #[DataProvider('animeUrls')]
    public function test_finds_the_site_and_the_id_in_an_anime_url(string $url, AnimeExternalSiteEnum $site, string $id): void
    {
        $this->assertSame(['site' => $site, 'id' => $id], AnimeExternalSiteEnum::match($url));
    }

    #[DataProvider('otherUrls')]
    public function test_ignores_a_url_without_a_known_anime(string $url): void
    {
        $this->assertNull(AnimeExternalSiteEnum::match($url));
    }
}
