<?php

namespace Tests\Feature\UkrainianData;

use App\Contracts\Services\UkrainianData\GlassMoonApi;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Exceptions\SourceBlockedException;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\GlassMoon\LaravelGlassMoonApi;
use App\Services\UkrainianData\GlassMoon\SaloonGlassMoonApi;
use App\Services\UkrainianData\Providers\GlassMoonProvider;
use Closure;
use GuzzleHttp\RequestOptions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\TestCase;

class GlassMoonApiTest extends TestCase
{
    private const CATEGORIES = [['id' => 97, 'slug' => 'all-anime'], ['id' => 113, 'slug' => 'anime-films']];

    /** @var list<array{path: string, query: array<string, string>, agent: string, timeouts: list<int|float>}> */
    private array $requests = [];

    #[TestWith(['laravel'])]
    #[TestWith(['saloon'])]
    public function test_a_missing_page_is_null_and_is_not_retried(string $client): void
    {
        $this->useClient($client, static fn (string $path): array => $path === '/pages/7' ? [404, ['code' => 'rest_post_invalid_id']] : [200, []]);

        $this->assertNull(app(GlassMoonApi::class)->page(7));
        $this->assertNull(app(GlassMoonApi::class)->page('no-such-page'));
        $this->assertCount(2, $this->requests);
    }

    #[TestWith(['laravel'])]
    #[TestWith(['saloon'])]
    public function test_a_page_is_requested_by_number_or_slug(string $client): void
    {
        $page = $this->page(5, [97]);
        $this->useClient($client, static fn (string $path): array => [200, $path === '/pages/5' ? $page : [$page]]);

        $this->assertSame([$page, $page], [app(GlassMoonApi::class)->page(5), app(GlassMoonApi::class)->page('page-5')]);
        $this->assertSame([['/pages/5', null], ['/pages', 'page-5']], array_map(static fn (array $request): array => [$request['path'], $request['query']['slug'] ?? null], $this->requests));
    }

    #[TestWith(['laravel'])]
    #[TestWith(['saloon'])]
    public function test_a_wrong_answer_is_an_error(string $client): void
    {
        $this->useClient($client, static fn (): array => [200, '<html>Checking your browser</html>']);

        $this->expectException(SourceRequestException::class);

        iterator_to_array(app(GlassMoonApi::class)->pages([97, 113]), false);
    }

    public function test_an_unknown_client_is_rejected(): void
    {
        config(['services.ukrainian_data.glassmoon_client' => 'curl']);

        $this->expectException(InvalidArgumentException::class);

        app(GlassMoonApi::class);
    }

    public function test_both_clients_return_the_same_pages_and_records(): void
    {
        $this->freezeTime();
        $results = [];

        foreach (['laravel' => LaravelGlassMoonApi::class, 'saloon' => SaloonGlassMoonApi::class] as $client => $class) {
            $this->useClient($client, fn (string $path, array $query): array => match (true) {
                $path === '/categories' => [200, self::CATEGORIES],
                $query['page'] === '1' => [200, [$this->page(3, [97]), $this->page(1, [97, 113])], ['X-WP-TotalPages' => '2']],
                default => [200, [$this->page(2, [113])], ['X-WP-TotalPages' => '2']],
            });
            $this->assertInstanceOf($class, app(GlassMoonApi::class));

            $provider = app(GlassMoonProvider::class);
            $references = [...$provider->pages()];
            $records = array_map(static fn (PageRef $reference): array => $provider->parse($provider->download($reference))->toArray(), $references);
            $requestCount = count($this->requests);

            $this->assertSame(3, $requestCount);
            $this->assertSame(['glassmoon-3', 'glassmoon-1', 'glassmoon-2'], array_column($references, 'id'));
            $this->assertSame(['97,113', '100', '2'], [$this->requests[2]['query']['categories'], $this->requests[2]['query']['per_page'], $this->requests[2]['query']['page']]);

            $results[] = [$references, $records, $this->requests];
        }

        $this->assertEquals($results[0], $results[1]);
    }

    #[TestWith(['laravel'])]
    #[TestWith(['saloon'])]
    public function test_refusal_stops_without_retry(string $client): void
    {
        foreach ([403, 429] as $status) {
            $this->useClient($client, static fn (): array => [$status, 'Refused']);

            try {
                app(GlassMoonApi::class)->categories();
                $this->fail('A refusal must stop the source.');
            } catch (SourceBlockedException $exception) {
                $this->assertStringContainsString((string) $status, $exception->getMessage());
                $this->assertSame('Refused', $exception->body);
            }

            $this->assertCount(1, $this->requests);
        }
    }

    #[TestWith(['laravel'])]
    #[TestWith(['saloon'])]
    public function test_search_keeps_the_categories_and_may_find_nothing(string $client): void
    {
        $this->useClient($client, static fn (): array => [200, []]);

        $this->assertSame([], iterator_to_array(app(GlassMoonApi::class)->pages([97, 113], 'Lucky Star'), false));
        $this->assertSame(['Lucky Star', '97,113'], [$this->requests[0]['query']['search'], $this->requests[0]['query']['categories']]);
    }

    #[TestWith(['laravel', 503])]
    #[TestWith(['laravel', null])]
    #[TestWith(['saloon', 503])]
    #[TestWith(['saloon', null])]
    public function test_transient_error_fails_after_one_retry(string $client, ?int $status): void
    {
        $this->useClient($client, static fn (): array => [$status, '']);

        try {
            app(GlassMoonApi::class)->categories();
            $this->fail('A repeated failure must be reported.');
        } catch (SourceRequestException $exception) {
            $this->assertSame($status, $exception->status);
        }

        $this->assertCount(2, $this->requests);
    }

    #[TestWith(['laravel', 503])]
    #[TestWith(['laravel', null])]
    #[TestWith(['saloon', 503])]
    #[TestWith(['saloon', null])]
    public function test_transient_error_retries_once(string $client, ?int $status): void
    {
        config(['services.ukrainian_data.delay' => 2]);
        $this->useClient($client, fn (): array => count($this->requests) === 1 ? [$status, ''] : [200, self::CATEGORIES]);
        $api = app(GlassMoonApi::class);

        $this->assertSame(['all-anime' => 97, 'anime-films' => 113], $api->categories());
        $api->categories();

        $this->assertCount(3, $this->requests);
        $this->assertSame([10, 60], $this->requests[0]['timeouts']);
        $this->assertSame('anime-metadata-fetcher/1.0', $this->requests[0]['agent']);
        Sleep::assertSequence([Sleep::for(2000)->milliseconds(), Sleep::for(2000)->milliseconds()]);
    }

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();

        parent::tearDown();
    }

    /**
     * @param list<int> $categories
     *
     * @return array<string, mixed>
     */
    private function page(int $id, array $categories): array
    {
        return [
            'id' => $id, 'slug' => "page-{$id}", 'link' => "https://gwean-maslinka.kiev.ua/page-{$id}", 'modified' => "2026-12-14T06:26:0{$id}",
            'title' => ['rendered' => "Назва {$id} / Name {$id} (2026)"], 'content' => ['rendered' => '<p>Озвучення: Перша</p>'], 'categories' => $categories,
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    private function record(string $url, string $agent, array $options): void
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->requests[] = [
            'path' => str_replace('/wp-json/wp/v2', '', (string) parse_url($url, PHP_URL_PATH)),
            'query' => $query,
            'agent' => $agent,
            'timeouts' => [(int) $options[RequestOptions::CONNECT_TIMEOUT], (int) $options[RequestOptions::TIMEOUT]],
        ];
    }

    /**
     * Give the same invented answers to the chosen HTTP client. A null status is a failed connection.
     *
     * @param Closure(string, array<string, string>): array{0: int|null, 1: array<mixed>|string, 2?: array<string, string>} $answer
     */
    private function useClient(string $client, Closure $answer): void
    {
        config(['services.ukrainian_data.glassmoon_client' => $client]);
        $this->requests = [];
        Sleep::fake();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        MockClient::destroyGlobal();

        if ($client === 'laravel') {
            Http::fake(function (Request $request, array $options) use ($answer) {
                $this->record($request->url(), $request->header('User-Agent')[0], $options);
                [$status, $body, $headers] = [...$answer($this->requests[array_key_last($this->requests)]['path'], $this->requests[array_key_last($this->requests)]['query']), []];

                return $status === null ? Http::failedConnection()($request) : Http::response($body, $status, $headers);
            });

            return;
        }

        MockClient::global(['*' => function (PendingRequest $request) use ($answer): MockResponse {
            $this->record((string) $request->createPsrRequest()->getUri(), (string) $request->headers()->get('User-Agent'), $request->config()->all());
            [$status, $body, $headers] = [...$answer($this->requests[array_key_last($this->requests)]['path'], $this->requests[array_key_last($this->requests)]['query']), []];

            return $status === null
                ? MockResponse::make()->throw(static fn (PendingRequest $request): FatalRequestException => new FatalRequestException(new RuntimeException('No connection'), $request))
                : MockResponse::make($body, $status, $headers);
        }]);
    }
}
