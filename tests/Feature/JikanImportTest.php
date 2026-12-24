<?php

namespace Tests\Feature;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Services\AnimeApi\CachedMalClient;
use App\Services\AnimeApi\JikanAnimeApiClientException;
use App\Services\AnimeApi\JikanAnimeDataProvider;
use App\Services\AnimeImport\AnimeImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\TestCase;

class JikanImportTest extends TestCase
{
    use RefreshDatabase;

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
        } catch (JikanAnimeApiClientException $error) {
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
        } catch (JikanAnimeApiClientException $error) {
            $this->assertStringContainsString('Failed to parse', $error->getMessage());
        }

        $this->assertSame([], $provider->getAnimeStaff(2));
        $this->assertSame(3, $http->getRequestsCount());
    }
}
