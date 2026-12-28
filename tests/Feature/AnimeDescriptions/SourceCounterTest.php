<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Jobs\RebuildSourceCountsJob;
use App\Domain\AnimeDescriptions\Sources\SourceCounter;
use App\Models\Anime;
use App\Models\AnimeSourceCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SourceCounterTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_prints_how_many_anime_have_sources(): void
    {
        Anime::factory()->create(['mal_id' => 7]);
        Anime::factory()->create(['mal_id' => 8]);

        $this->artisan('descriptions:index')->expectsOutput('{"counted":1}')->assertSuccessful();
    }

    public function test_job_rebuilds_the_counts(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 7]);

        RebuildSourceCountsJob::dispatch();

        $this->assertDatabaseHas('anime_source_counts', ['anime_id' => $anime->id, 'ukrainian' => 2, 'wikipedia' => 0, 'ann' => 1]);
    }

    public function test_rebuild_counts_files_and_the_query_adds_mal(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 7, 'synopsis' => 'A detective.']);
        $withoutSources = Anime::factory()->create(['mal_id' => 8, 'synopsis' => ' ']);
        app(SourceCounter::class)->rebuild();

        $this->assertSame(4, $this->total($anime));
        $this->assertSame(0, $this->total($withoutSources));
        $this->assertSame([$anime->id], Anime::query()->whereDescriptionSourcesAtLeast(4)->pluck('id')->all());
        $this->assertSame([], Anime::query()->whereDescriptionSourcesAtLeast(5)->pluck('id')->all());

        $anime->update(['synopsis' => null]);

        $this->assertSame(3, $this->total($anime));
    }

    public function test_rebuild_removes_counts_of_vanished_files(): void
    {
        Anime::factory()->create(['mal_id' => 7]);
        app(SourceCounter::class)->rebuild();
        Storage::disk('local')->delete(['uk-data/anime/mal-7.json', 'uk-data/ann/mal-7.json']);

        app(SourceCounter::class)->rebuild();

        $this->assertSame(0, AnimeSourceCount::query()->count());
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('uk-data/anime/mal-7.json', (string) json_encode([
            'descriptions_uk' => [['text' => 'Один', 'sources' => ['toloka-1']], ['text' => 'Два', 'sources' => ['toloka-2']]],
            'releases' => [],
        ]));
        Storage::disk('local')->put('uk-data/ann/mal-7.json', (string) json_encode([
            'entries' => [['url' => 'https://www.animenewsnetwork.com/', 'also_used_for' => [], 'plot' => 'Plot.']],
        ]));
    }

    private function total(Anime $anime): int
    {
        return (int) Anime::query()->withDescriptionSourceTotal()->whereKey($anime->id)->sole()->getAttribute('description_sources_total');
    }
}
