<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Jobs\CollectSourcesJob;
use App\Domain\AnimeDescriptions\Sources\SourceCollector;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\RecordStore;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class CollectSourcesTest extends TestCase
{
    use RefreshDatabase;

    private const ANN = 'https://cdn.animenewsnetwork.com/encyclopedia/api.xml*';
    private const WIKIDATA = 'https://query.wikidata.org/sparql';

    public function test_a_big_import_continues_in_the_next_run(): void
    {
        $this->fakeSites();
        Anime::factory()->count(41)->create(['last_synced_at' => now()]);

        $this->runJob();

        $this->assertSame(1, Anime::query()->awaitingSources()->count());
        Queue::assertPushed(CollectSourcesJob::class, 1);

        $this->runJob();

        $this->assertSame(0, Anime::query()->awaitingSources()->count());
        Queue::assertPushed(CollectSourcesJob::class, 1);
    }

    public function test_a_refusal_keeps_the_anime_waiting_but_links_ukrainian_pages(): void
    {
        $anime = $this->importedAnime();
        $this->fakeSites(annStatus: 403);

        $this->runJob();

        $this->assertNull($anime->refresh()->sources_collected_at);
        $this->assertDatabaseHas('anime_source_counts', ['anime_id' => $anime->id, 'ukrainian' => 1, 'ann' => 0]);
        Queue::assertNothingPushed();
    }

    public function test_importing_a_known_anime_again_does_not_start_collecting(): void
    {
        Anime::factory()->create(['mal_id' => 10, 'sources_collected_at' => now()]);

        $this->import(10);

        Queue::assertNothingPushed();
    }

    public function test_importing_a_new_anime_starts_collecting(): void
    {
        $this->import(10);

        Queue::assertPushed(CollectSourcesJob::class, 1);
        $this->assertSame([10], Anime::query()->awaitingSources()->pluck('mal_id')->all());
    }

    public function test_nothing_is_requested_without_waiting_anime(): void
    {
        Http::preventStrayRequests();
        Anime::factory()->create(['last_synced_at' => null]);
        Anime::factory()->create(['last_synced_at' => now(), 'sources_collected_at' => now()]);

        $this->runJob();

        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_sources_of_a_new_anime_are_collected_linked_and_counted(): void
    {
        $anime = $this->importedAnime();
        $this->fakeSites();
        $updatedAt = $anime->refresh()->updated_at;
        $this->travel(1)->hours();

        $this->runJob();

        $this->assertDatabaseHas('anime_source_counts', ['anime_id' => $anime->id, 'ukrainian' => 1, 'wikipedia' => 0, 'ann' => 1]);
        $this->assertNotNull($anime->refresh()->sources_collected_at);
        $this->assertEquals($updatedAt, $anime->updated_at);
        Queue::assertNothingPushed();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->forgetInstance(SourceCollector::class);
        Queue::fake();
        Sleep::fake();
        Storage::fake('local');
    }

    private function fakeSites(int $annStatus = 200): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::WIKIDATA => static fn (Request $request) => Http::response(['results' => ['bindings' => str_contains((string) $request['query'], 'wdt:P1985')
                ? [['mal' => ['value' => '10'], 'ann' => ['value' => '1010']]]
                : []]]),
            self::ANN => Http::response(
                '<ann><anime id="1010" type="TV" name="Name" generated-on="2026-12-28T08:17:43Z"><info type="Main title" lang="EN">Name</info><info type="Plot Summary">A detective.</info></anime></ann>',
                $annStatus,
            ),
        ]);
    }

    private function import(int $malId): void
    {
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')
            ->andReturn(new AnimeDto($malId, 'Psycho-Pass', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING));

        app(AnimeImportService::class)->importBaseAnimeByMalId($malId, true);
    }

    /**
     * An anime with a Ukrainian page that was collected before the import.
     */
    private function importedAnime(): Anime
    {
        app(RecordStore::class)->putRecord(new SourceRecord(
            'toloka-1',
            UkDataSourceEnum::Toloka,
            'https://toloka.to/t1',
            null,
            '2026-12-28T00:00:00+00:00',
            type: AnimeTypeEnum::TV,
            titlesUk: ['Психопаспорт'],
            titlesOriginal: ['Psycho-Pass'],
            yearFrom: 2012,
            yearTo: 2012,
            description: 'Детективи майбутнього.',
        ));

        return Anime::factory()->create([
            'mal_id' => 10,
            'title' => 'Psycho-Pass',
            'type' => AnimeTypeEnum::TV,
            'aired_from' => '2012-10-12',
            'last_synced_at' => now(),
        ]);
    }

    private function runJob(): void
    {
        app()->call([new CollectSourcesJob(), 'handle']);
    }
}
