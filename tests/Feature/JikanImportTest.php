<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Exceptions\UnreadableAnimeDataException;
use App\Domain\Catalog\Enums\DatePrecisionEnum;
use App\Integrations\Jikan\CachedMalClient;
use App\Integrations\Jikan\JikanAnimeDataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\TestCase;

class JikanImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_first_episode_page_is_valid_only_without_continuation(): void
    {
        config(['services.anime_import.cache_store' => 'array', 'services.anime_import.api_delay' => 0]);
        $http = new MockHttpClient([
            new MockResponse($this->episodePage(null, false)),
            new MockResponse($this->episodePage(null, true)),
        ]);
        $provider = new JikanAnimeDataProvider(new CachedMalClient($http));

        $this->assertSame([], $provider->getAnimeEpisodes(1));
        $this->expectException(AnimeDataProviderException::class);
        $this->expectExceptionMessage('Incomplete episode list');
        $provider->getAnimeEpisodes(2);
    }

    public function test_empty_promised_episode_page_fails_import(): void
    {
        config(['services.anime_import.cache_store' => 'array', 'services.anime_import.api_delay' => 0]);
        $http = new MockHttpClient([
            new MockResponse($this->episodePage(1, true)),
            new MockResponse($this->episodePage(null, false)),
            new MockResponse($this->episodePage(101, false)),
        ]);
        $provider = new JikanAnimeDataProvider(new CachedMalClient($http));

        try {
            $provider->getAnimeEpisodes(1);
            $this->fail('Incomplete episode list was accepted.');
        } catch (AnimeDataProviderException $error) {
            $this->assertStringContainsString('Incomplete episode list', $error->getMessage());
        }

        $this->assertSame([1, 101], array_column($provider->getAnimeEpisodes(1), 'number'));
        $this->assertSame(3, $http->getRequestsCount());
    }

    public function test_failed_pages_are_not_cached_and_cast_and_staff_share_one_request(): void
    {
        config(['services.anime_import.cache_store' => 'array', 'services.anime_import.api_delay' => 0]);
        $http = new MockHttpClient([
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('<html><body><div id="content"><div><h2>Staff</h2></div></div></body></html>'),
        ]);
        $provider = new JikanAnimeDataProvider(new CachedMalClient($http));

        try {
            $provider->getAnimeCharacters(1);
            $this->fail('Expected a rate limit error.');
        } catch (AnimeDataProviderException $error) {
            $this->assertSame(429, $error->getCode());
        }

        $this->assertSame([], $provider->getAnimeCharacters(1));
        $this->assertSame([], $provider->getAnimeStaff(1));
        $this->assertSame(2, $http->getRequestsCount());
    }

    public function test_live_import_persists_cowboy_bebop_with_relations(): void
    {
        if (getenv('JIKAN_LIVE_TEST') !== '1') {
            $this->markTestSkipped('Set JIKAN_LIVE_TEST=1 to contact MyAnimeList.');
        }

        Queue::fake();
        config(['services.anime_import.cache_store' => 'array']);
        $anime = app(AnimeImportService::class)->importAnimeByMalId(1);
        $this->assertNotNull($anime);
        $this->assertSame('Cowboy Bebop', $anime->title);
        $this->assertCount(26, $anime->episodes);
        $this->assertNotEmpty($anime->characters);
        $this->assertNotEmpty($anime->people);
        $this->assertNotEmpty($anime->promotionVideos);
        $this->assertNotEmpty($anime->studios);
        $provider = app(AnimeDataProvider::class);
        $this->assertNotEmpty($provider->getSeasonalAnime(2024, 'spring'));
        $this->assertNotEmpty($provider->getTopAnime());
        $this->assertNotEmpty($provider->searchAnime('Trigun'));
    }

    public function test_parser_failure_evicts_invalid_html_and_bad_gateway_is_retried(): void
    {
        config(['services.anime_import.cache_store' => 'array', 'services.anime_import.api_delay' => 0]);
        $http = new MockHttpClient([
            new MockResponse('<html>Invalid page</html>'),
            new MockResponse('', ['http_code' => 502]),
            new MockResponse('<html><body><div><h2>Staff</h2></div></body></html>'),
        ]);
        $provider = new JikanAnimeDataProvider(new CachedMalClient($http));
        try {
            $provider->getAnimeStaff(2);
            $this->fail('Expected an invalid page error.');
        } catch (UnreadableAnimeDataException $error) {
            $this->assertStringContainsString('Failed to parse', $error->getMessage());
        }

        $this->assertSame([], $provider->getAnimeStaff(2));
        $this->assertSame(3, $http->getRequestsCount());
    }

    public function test_studio_website_and_partial_founding_date_are_read_from_its_page(): void
    {
        config(['services.anime_import.cache_store' => 'array', 'services.anime_import.api_delay' => 0]);
        $provider = new JikanAnimeDataProvider(new CachedMalClient(new MockHttpClient(new MockResponse(<<<'HTML'
            <html><head><meta property="og:url" content="https://myanimelist.net/anime/producer/11/Madhouse"></head><body>
            <div id="contentWrapper"><h1 class="title-name">Madhouse</h1>
            <div id="content">
                <div><div class="logo"><img data-src="https://cdn.myanimelist.net/logo"></div>
                    <div class="user-profile-sns mb16"><span><a href="https://www.madhouse.co.jp/">madhouse.co.jp</a></span></div>
                    <div class="spaceit_pad"><span class="dark_text">Established:</span> Oct, 1972</div></div>
                <div><div class="navi-seasonal"><div><ul><li>All (1)</li></ul></div></div></div>
            </div></div></body></html>
            HTML))));

        $details = $provider->getStudioDetails(11);

        $this->assertSame('https://www.madhouse.co.jp/', $details?->website);
        $this->assertSame('1972-10-01', $details->establishedAt?->toDateString());
        $this->assertSame(DatePrecisionEnum::Month, $details->establishedPrecision);
    }

    private function episodePage(?int $number, bool $hasNextPage): string
    {
        $link = $hasNextPage ? '<a class="link" href="?offset=100">2</a>' : '';
        $episode = $number === null ? '' : <<<HTML
            <table class="js-watch-episode-list"><tbody><tr>
                <td class="episode-number">{$number}</td>
                <td class="episode-title"><a href="/episode/{$number}">Pilot</a><span class="di-ib"></span></td>
                <td class="episode-aired">Jan 1, 2020</td>
            </tr></tbody></table>
            HTML;

        return <<<HTML
            <div id="content"><table><tbody><tr><td></td><td>
                <div></div><div><div></div><div><div></div><div><div>{$link}</div></div></div></div>
                {$episode}
            </td></tr></tbody></table></div>
            HTML;
    }
}
