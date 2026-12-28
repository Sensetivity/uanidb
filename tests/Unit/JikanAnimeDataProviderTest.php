<?php

namespace Tests\Unit;

use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Integrations\Jikan\JikanAnimeDataProvider;
use App\Integrations\Jikan\JikanAnimeMapper;
use Jikan\Exception\BadResponseException;
use Jikan\Model\Anime\AnimeEpisode;
use Jikan\Model\Anime\AnimeVideos;
use Jikan\Model\Anime\EpisodeListItem;
use Jikan\Model\Anime\Episodes;
use Jikan\Model\Anime\PromoListItem;
use Jikan\Model\Character\Character;
use Jikan\Model\Common\Title;
use Jikan\Model\Common\Url;
use Jikan\Model\Common\YoutubeMeta;
use Jikan\Model\Person\Person;
use Jikan\Model\Producer\Producer;
use Jikan\Model\Resource\WrapImageResource\WrapImageResource;
use Jikan\Model\Search\AnimeSearch;
use Jikan\Model\Search\AnimeSearchListItem;
use Jikan\Model\Seasonal\Seasonal;
use Jikan\Model\Seasonal\SeasonalAnime;
use Jikan\Model\Top\TopAnime;
use Jikan\Model\Top\TopAnimeListItem;
use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Anime\AnimeEpisodesRequest;
use PHPUnit\Framework\TestCase;

class JikanAnimeDataProviderTest extends TestCase
{
    public function test_anime_not_found_returns_null(): void
    {
        $client = $this->createStub(MalClient::class);
        $client->method('getAnime')->willThrowException(new BadResponseException('Missing', 404));

        $this->assertNull((new JikanAnimeDataProvider($client))->getAnime(1));
    }

    public function test_character_and_person_details_are_mapped(): void
    {
        $character = $this->createStub(Character::class);
        $character->method('getAbout')->willReturn("Tom &amp; Jerry\nHeight: 185 cm");
        $character->method('getNameKanji')->willReturn('スパイク');
        $person = $this->createStub(Person::class);
        $person->method('getAbout')->willReturn(null);
        $person->method('getFamilyName')->willReturn('石塚');
        $person->method('getGivenName')->willReturn('運昇');
        $person->method('getBirthday')->willReturn(new \DateTimeImmutable('1951-05-16'));
        $client = $this->createStub(MalClient::class);
        $client->method('getCharacter')->willReturn($character);
        $client->method('getPerson')->willReturn($person);
        $provider = new JikanAnimeDataProvider($client);

        $details = $provider->getCharacterDetails(1);
        $this->assertSame("Tom & Jerry\nHeight: 185 cm", $details->about);
        $this->assertSame('スパイク', $details->japaneseName);

        $details = $provider->getPersonDetails(1);
        $this->assertNull($details->about);
        $this->assertSame('石塚運昇', $details->japaneseName);
        $this->assertSame('1951-05-16', $details->birthDate->toDateString());
    }

    public function test_details_not_found_returns_null(): void
    {
        $client = $this->createStub(MalClient::class);
        $client->method('getCharacter')->willThrowException(new BadResponseException('Missing', 404));
        $client->method('getPerson')->willThrowException(new BadResponseException('Missing', 404));
        $client->method('getAnimeEpisode')->willThrowException(new BadResponseException('Missing', 404));
        $provider = new JikanAnimeDataProvider($client);

        $this->assertNull($provider->getCharacterDetails(1));
        $this->assertNull($provider->getPersonDetails(1));
        $this->assertNull($provider->getEpisodeDetails(1, 1));
    }

    public function test_episode_details_are_mapped(): void
    {
        $episode = $this->createStub(AnimeEpisode::class);
        $episode->method('getTitle')->willReturn('Asteroid Blues');
        $episode->method('getSynopsis')->willReturn('Spike &amp; Jet');
        $episode->method('getDuration')->willReturn(1435);
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeEpisode')->willReturn($episode);

        $details = (new JikanAnimeDataProvider($client))->getEpisodeDetails(1, 5);

        $this->assertSame(['Spike & Jet', 24, 5], [$details->synopsis, $details->duration, $details->number]);
    }

    public function test_episode_pagination_preserves_mal_episode_numbers(): void
    {
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeEpisodes')->willReturnCallback(function (AnimeEpisodesRequest $request): Episodes {
            $this->assertContains($request->getPage(), [0, 100]);
            $episode = $this->createStub(EpisodeListItem::class);
            $episode->method('getMalId')->willReturn($request->getPage() + 1);
            $episode->method('getScore')->willReturn($request->getPage() === 0 ? 4.4 : null);
            $response = $this->createStub(Episodes::class);
            $response->method('getResults')->willReturn([$episode]);
            $response->method('hasNextPage')->willReturn($request->getPage() === 0);

            return $response;
        });

        $episodes = (new JikanAnimeDataProvider($client))->getAnimeEpisodes(1);
        $this->assertSame([1, 101], array_column($episodes, 'number'));
        $this->assertSame([4.4, null], array_column($episodes, 'rating'));
    }

    public function test_full_and_summary_payloads_preserve_identity_and_optional_fields(): void
    {
        $summary = ['mal_id' => 42, 'type' => 'TV Special', 'title' => 'Example'];
        $item = (new JikanAnimeMapper())->map($summary);
        $this->assertSame(42, $item->malId);
        $this->assertSame(AnimeTypeEnum::SPECIAL, $item->type);
        $this->assertNull($item->airedFrom);
        $this->assertNull($item->duration);
        $this->assertSame([], $item->titles);

        $full = (new JikanAnimeMapper())->map($summary + [
            'aired' => ['from' => '2020-03-01', 'to' => '2020-04-01'],
            'duration' => '1 hr 45 min',
            'titles' => [['type' => 'English', 'title' => 'Translated']],
        ]);
        $this->assertSame('2020-03-01', $full->airedFrom->toDateString());
        $this->assertSame('2020-04-01', $full->airedTo->toDateString());
        $this->assertSame(105, $full->duration);
        $this->assertSame('Translated', $full->titles[0]->title);
    }

    public function test_get_anime_videos_maps_promo_trailers_and_skips_missing_urls(): void
    {
        $trailer = $this->createStub(YoutubeMeta::class);
        $trailer->method('getUrl')->willReturn('https://youtube.com/watch?v=abc');
        $promo = $this->createStub(PromoListItem::class);
        $promo->method('getTitle')->willReturn('PV 1');
        $promo->method('getTrailer')->willReturn($trailer);
        $incomplete = $this->createStub(PromoListItem::class);
        $incomplete->method('getTrailer')->willReturn($this->createStub(YoutubeMeta::class));
        $response = $this->createStub(AnimeVideos::class);
        $response->method('getPromos')->willReturn([$incomplete, $promo]);
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeVideos')->willReturn($response);

        $videos = (new JikanAnimeDataProvider($client))->getAnimeVideos(3268);

        $this->assertCount(1, $videos);
        $this->assertSame('PV 1', $videos[0]->title);
        $this->assertSame('https://youtube.com/watch?v=abc', $videos[0]->videoUrl);
    }

    public function test_get_anime_videos_wraps_parser_errors(): void
    {
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeVideos')->willThrowException(new \TypeError('Malformed payload'));

        $this->expectException(AnimeDataProviderException::class);
        $this->expectExceptionMessage('Malformed payload');
        (new JikanAnimeDataProvider($client))->getAnimeVideos(1);
    }

    public function test_list_responses_map_only_available_anime_details(): void
    {
        $found = $this->createStub(AnimeSearchListItem::class);
        $seasonal = $this->createStub(SeasonalAnime::class);
        $ranked = $this->createStub(TopAnimeListItem::class);
        foreach ([$found, $seasonal, $ranked] as $item) {
            $item->method('getMalId')->willReturn(42);
            $item->method('getTitle')->willReturn('Example');
            $item->method('getType')->willReturn('TV Special');
        }
        $found->method('getSynopsis')->willReturn('Search result');
        $ranked->method('getRank')->willReturn(8);

        $search = $this->createStub(AnimeSearch::class);
        $search->method('getResults')->willReturn([$found]);
        $season = $this->createStub(Seasonal::class);
        $season->method('getAnime')->willReturn([$seasonal]);
        $top = $this->createStub(TopAnime::class);
        $top->method('getResults')->willReturn([$ranked]);
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeSearch')->willReturn($search);
        $client->method('getSeasonal')->willReturn($season);
        $client->method('getTopAnime')->willReturn($top);
        $provider = new JikanAnimeDataProvider($client);

        $result = $provider->searchAnime('Example')[0];
        $premiere = $provider->getSeasonalAnime(2023, 'spring')[0];
        $ranking = $provider->getTopAnime()[0];
        foreach ([$result, $premiere, $ranking] as $dto) {
            $this->assertSame(42, $dto->malId);
            $this->assertSame(AnimeTypeEnum::SPECIAL, $dto->type);
            $this->assertNull($dto->duration);
        }
        $this->assertSame('Search result', $result->synopsis);
        $this->assertSame([2023, 'spring'], [$premiere->year, $premiere->season]);
        $this->assertSame(8, $ranking->rank);
        $this->assertNull($ranking->synopsis);
    }

    public function test_missing_promos_return_an_empty_list(): void
    {
        $client = $this->createStub(MalClient::class);
        $client->method('getAnimeVideos')->willReturn($this->createStub(AnimeVideos::class));

        $this->assertSame([], (new JikanAnimeDataProvider($client))->getAnimeVideos(1));
    }

    public function test_studio_details_are_mapped(): void
    {
        $studio = $this->createStub(Producer::class);
        $studio->method('getAbout')->willReturn('Tom &amp; Jerry studio');
        $studio->method('getExternalLinks')->willReturn([
            new Url('x.com', 'https://x.com/OneWOstudio'),
            new Url('100studio.jp', 'https://100studio.jp/'),
        ]);
        $studio->method('getEstablished')->willReturn(new \DateTimeImmutable('2018-03-14'));
        $studio->method('getImages')->willReturnOnConsecutiveCalls(
            WrapImageResource::factory('https://cdn.myanimelist.net/s/common/company_logos/logo'),
            WrapImageResource::factory('https://cdn.myanimelist.net/images/company_no_picture.png'),
        );
        $studio->method('getTitles')->willReturn([
            new Title(Title::TYPE_DEFAULT, '100studio'),
            new Title('Japanese', 'ワンダブルオースタジオ'),
        ]);
        $client = $this->createStub(MalClient::class);
        $client->method('getProducer')->willReturn($studio);
        $provider = new JikanAnimeDataProvider($client);

        $details = $provider->getStudioDetails(1);
        $this->assertSame('Tom & Jerry studio', $details?->about);
        $this->assertSame('ワンダブルオースタジオ', $details->japaneseName);
        $this->assertSame('2018-03-14', $details->establishedAt?->toDateString());
        $this->assertSame('https://100studio.jp/', $details->website);
        $this->assertSame('https://cdn.myanimelist.net/s/common/company_logos/logo', $details->logoUrl);
        $this->assertNull($provider->getStudioDetails(1)?->logoUrl);
    }
}
