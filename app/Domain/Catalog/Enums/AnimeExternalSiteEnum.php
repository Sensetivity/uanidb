<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum AnimeExternalSiteEnum: int implements HasLabel
{
    case AniDb = 1;
    case AniList = 2;
    case AnimePlanet = 8;
    case AniSearch = 5;
    case Ann = 3;
    case Kitsu = 4;
    case LiveChart = 6;
    case Simkl = 7;

    public function getLabel(): string
    {
        return match ($this) {
            self::AniDb => 'AniDB',
            self::AniList => 'AniList',
            self::AnimePlanet => 'Anime-Planet',
            self::AniSearch => 'aniSearch',
            self::Ann => 'ANN',
            self::Kitsu => 'Kitsu',
            self::LiveChart => 'LiveChart',
            self::Simkl => 'Simkl',
        };
    }

    /**
     * Find the site and the anime ID in an address.
     *
     * @return array{site: self, id: string}|null
     */
    public static function match(string $url): ?array
    {
        foreach (self::cases() as $site) {
            if (preg_match("~^https?://(?:www\.)?{$site->pattern()}~i", $url, $matches)) {
                return ['site' => $site, 'id' => $matches[1]];
            }
        }

        return null;
    }

    public function url(string $externalId): string
    {
        return match ($this) {
            self::AniDb => 'https://anidb.net/anime/',
            self::AniList => 'https://anilist.co/anime/',
            self::AnimePlanet => 'https://www.anime-planet.com/anime/',
            self::AniSearch => 'https://www.anisearch.com/anime/',
            self::Ann => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=',
            self::Kitsu => 'https://kitsu.app/anime/',
            self::LiveChart => 'https://www.livechart.me/anime/',
            self::Simkl => 'https://simkl.com/anime/',
        } . $externalId;
    }

    private function pattern(): string
    {
        return match ($this) {
            self::AniDb => 'anidb\.net/(?:anime/|\S*[?&]aid=)(\d+)',
            self::AniList => 'anilist\.co/anime/(\d+)',
            self::AnimePlanet => 'anime-planet\.com/anime/([^/?#\s]+)',
            self::AniSearch => 'anisearch\.com/anime/(\d+)',
            self::Ann => 'animenewsnetwork\.com/encyclopedia/anime\.php\?id=(\d+)',
            self::Kitsu => 'kitsu\.(?:app|io)/anime/(\d+)',
            self::LiveChart => 'livechart\.me/anime/(\d+)',
            self::Simkl => 'simkl\.com/anime/(\d+)',
        };
    }
}
