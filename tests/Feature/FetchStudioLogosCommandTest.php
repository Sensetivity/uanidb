<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Jikan\Exception\BadResponseException;
use Jikan\Model\Producer\Producer;
use Jikan\Model\Resource\WrapImageResource\WrapImageResource;
use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Producer\ProducerRequest;
use Mockery\MockInterface;
use Tests\TestCase;

class FetchStudioLogosCommandTest extends TestCase
{
    private const LOGO = 'https://cdn.myanimelist.net/s/common/company_logos/logo_600x600_i?s=1';
    private const PLACEHOLDER = 'https://cdn.myanimelist.net/images/company_no_picture.png';

    private MalClient&MockInterface $client;
    private string $path;

    public function test_invalid_file_is_reported_and_kept(): void
    {
        File::put($this->path, 'not json');

        $this->artisan('studios:fetch-logos')->assertFailed();

        $this->assertSame('not json', File::get($this->path));
    }

    public function test_placeholder_is_not_saved_as_a_logo(): void
    {
        $this->writeStudios([
            ['id' => '1', 'name' => 'New'],
            ['id' => '2', 'name' => 'Saved earlier', 'source_logo_url' => 'https://myanimelist.net/images/company_no_picture.png'],
        ]);
        $this->client->shouldReceive('getProducer')->twice()->andReturn($this->producer(self::PLACEHOLDER));

        $this->artisan('studios:fetch-logos', ['--delay' => 0, '--skip-existing' => true])->assertSuccessful();

        $this->assertSame([['id' => '1', 'name' => 'New'], ['id' => '2', 'name' => 'Saved earlier']], $this->readStudios());
    }

    public function test_rate_limit_stops_the_run_and_keeps_fetched_logos(): void
    {
        $this->writeStudios([['id' => '1', 'name' => 'A'], ['id' => '2', 'name' => 'B'], ['id' => '3', 'name' => 'C']]);
        $this->client->shouldReceive('getProducer')->twice()->andReturnUsing(
            fn (ProducerRequest $request): Producer => $request->getId() === 1
                ? $this->producer(self::LOGO)
                : throw new BadResponseException('429 on page', 429),
        );

        $this->artisan('studios:fetch-logos', ['--delay' => 0])->assertFailed();

        $this->assertSame([self::LOGO, null, null], array_map(
            fn (array $studio): ?string => $studio['source_logo_url'] ?? null,
            $this->readStudios(),
        ));
    }

    public function test_studio_missing_on_mal_does_not_stop_the_others(): void
    {
        $this->writeStudios([['id' => '1', 'name' => 'Deleted'], ['id' => '2', 'name' => 'B']]);
        $this->client->shouldReceive('getProducer')->twice()->andReturnUsing(
            fn (ProducerRequest $request): Producer => $request->getId() === 2
                ? $this->producer(self::LOGO)
                : throw new BadResponseException('404 on page', 404),
        );

        $this->artisan('studios:fetch-logos', ['--delay' => 0])
            ->expectsOutputToContain('1 logos fetched, 0 skipped, 1 failed')
            ->assertSuccessful();

        $this->assertSame(self::LOGO, $this->readStudios()[1]['source_logo_url']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $storage = sys_get_temp_dir() . '/studio-logos-' . uniqid();
        File::ensureDirectoryExists($storage . '/app/dump');
        $this->app->useStoragePath($storage);
        $this->path = storage_path('app/dump/studios.json');
        $this->client = $this->mock(MalClient::class);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($storage));
    }

    private function producer(string $logo): Producer
    {
        $producer = $this->createStub(Producer::class);
        $producer->method('getImages')->willReturn(WrapImageResource::factory($logo));

        return $producer;
    }

    /** @return list<array<string, string>> */
    private function readStudios(): array
    {
        return json_decode(File::get($this->path), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, string>> $studios */
    private function writeStudios(array $studios): void
    {
        File::put($this->path, json_encode($studios, JSON_THROW_ON_ERROR));
    }
}
