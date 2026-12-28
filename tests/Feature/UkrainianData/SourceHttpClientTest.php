<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Support\SourceHttpClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SourceHttpClientTest extends TestCase
{
    public function test_a_missing_page_is_not_retried(): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['site.test/*' => Http::response('', 404)]);

        try {
            app(SourceHttpClient::class)->get(UkDataSourceEnum::AniTube, 'https://site.test/1');
            $this->fail('A missing page must be reported.');
        } catch (SourceRequestException $exception) {
            $this->assertSame(404, $exception->status);
        }

        Http::assertSentCount(1);
    }

    #[TestWith([403])]
    #[TestWith([429])]
    public function test_a_refusal_stops_the_source_without_a_retry(int $status): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['site.test/*' => Http::response('', $status)]);

        try {
            app(SourceHttpClient::class)->get(UkDataSourceEnum::AniTube, 'https://site.test/1');
            $this->fail('A refusal must stop the source.');
        } catch (SourceBlockedException $exception) {
            $this->assertStringContainsString((string) $status, $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_a_repeated_failure_names_the_page(): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['site.test/*' => Http::failedConnection()]);

        $this->expectException(SourceRequestException::class);
        $this->expectExceptionMessage('https://site.test/1');

        app(SourceHttpClient::class)->get(UkDataSourceEnum::AniTube, 'https://site.test/1');
    }

    public function test_a_temporary_failure_is_retried_once(): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['site.test/*' => Http::sequence()->push('', 503)->push('ok')]);

        $this->assertSame('ok', app(SourceHttpClient::class)->get(UkDataSourceEnum::AniTube, 'https://site.test/1'));
        Http::assertSentCount(2);
    }

    public function test_it_pauses_between_requests(): void
    {
        config(['services.ukrainian_data.delay' => 2]);
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['site.test/*' => Http::response('ok')]);
        $client = app(SourceHttpClient::class);

        $client->get(UkDataSourceEnum::AniTube, 'https://site.test/1');
        $client->get(UkDataSourceEnum::AniTube, 'https://site.test/2');
        $client->get(UkDataSourceEnum::AniTube, 'https://site.test/3');

        Sleep::assertSequence([Sleep::for(2000)->milliseconds(), Sleep::for(2000)->milliseconds()]);
    }
}
