<?php

namespace Tests\Feature\UkrainianData;

use App\Models\Anime;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FetchAnnCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const API = 'https://cdn.animenewsnetwork.com/encyclopedia/api.xml';
    private const WIKIDATA = 'https://query.wikidata.org/sparql';

    public function test_a_failed_batch_does_not_stop_the_others(): void
    {
        $this->fakeSite(array_map(static fn (int $id): array => [$id, $id + 1000], range(1, 51)), static fn (array $ids): mixed => count($ids) === 50 ? Http::response('<html>Error') : null);

        $this->artisan('uk-data:ann')->expectsOutputToContain('1 anime saved')->assertSuccessful();

        Storage::disk('local')->assertMissing('uk-data/ann/mal-1.json');
        $this->assertSame(1051, $this->file(51)['entries'][0]['ann_id']);
    }

    #[TestWith([403])]
    #[TestWith([429])]
    public function test_a_refusal_stops_the_run_and_keeps_what_was_received(int $status): void
    {
        $this->fakeSite(array_map(static fn (int $id): array => [$id, $id + 1000], range(1, 101)), static fn (array $ids): mixed => in_array(1051, $ids, true) ? Http::response('', $status) : null);

        $this->artisan('uk-data:ann')->assertFailed();

        Http::assertSentCount(3);
        Storage::disk('local')->assertExists('uk-data/ann/mal-50.json');
        Storage::disk('local')->assertMissing('uk-data/ann/mal-51.json');
    }

    public function test_an_entry_is_saved_with_its_facts_and_source(): void
    {
        $this->fakeSite([[10, 13450]], static fn (): mixed => Http::response(<<<'XML'
            <ann><anime id="13450" type="OAV" name="Name" precision="OAV" generated-on="2026-12-28T08:17:43Z">
            <related-prev rel="spinoff of" id="6704"/><related-next rel="sequel" id="6705"/>
            <info type="Picture" src="x.jpg"><img src="x.jpg"/></info>
            <info type="Main title" lang="EN">Name</info>
            <info type="Alternative title" lang="UK">Назва</info>
            <info type="Genres">action</info><info type="Themes">war</info><info type="Themes">mecha</info>
            <info type="Plot Summary">First  line &amp;
            second. &lt;em class=de-emphasized&gt;(from manga)&lt;/em&gt;</info>
            <info type="Number of episodes">5</info>
            <info type="Vintage">2012-08-04 (screened)</info>
            <episode num="1"><title lang="EN">Start</title><title lang="JA">始</title></episode><episode num="2"/>
            </anime></ann>
            XML));

        $this->artisan('uk-data:ann')->expectsOutputToContain('1 anime saved')->assertSuccessful();

        $file = $this->file(10);
        $entry = $file['entries'][0];
        $this->assertSame([10, 'Anime 10'], [$file['mal_id'], $file['title']]);
        $this->assertSame(['Anime News Network', 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=13450', '2026-12-28T08:17:43Z'], [$entry['attribution'], $entry['url'], $entry['generated_at']]);
        $this->assertSame([['language' => 'en', 'title' => 'Name'], ['language' => 'uk', 'title' => 'Назва']], $entry['titles']);
        $this->assertSame(['OAV', ['action'], ['war', 'mecha'], 'First line & second. (from manga)', 5, ['2012-08-04 (screened)']], [$entry['type'], $entry['genres'], $entry['themes'], $entry['plot'], $entry['episodes_total'], $entry['vintage']]);
        $this->assertSame([['number' => '1', 'titles' => [['language' => 'en', 'title' => 'Start'], ['language' => 'ja', 'title' => '始']]]], $entry['episodes']);
        $this->assertSame([['relation' => 'spinoff of', 'ann_id' => 6704], ['relation' => 'sequel', 'ann_id' => 6705]], $entry['related']);
    }

    public function test_an_entry_unknown_to_ann_is_reported(): void
    {
        $this->fakeSite([[10, 1], [20, 2]], fn (): mixed => Http::response('<ann>' . $this->entry(2) . '<warning>no result for anime=1</warning></ann>'));

        $this->artisan('uk-data:ann')->expectsOutputToContain('no entry 1')->assertSuccessful();

        Storage::disk('local')->assertMissing('uk-data/ann/mal-10.json');
        Storage::disk('local')->assertExists('uk-data/ann/mal-20.json');
    }

    public function test_entries_are_requested_together_and_mark_shared_use(): void
    {
        $this->fakeSite([[10, 1], [10, 2], [20, 2]]);
        Anime::factory()->create(['mal_id' => 30, 'title' => 'Unknown']);

        $this->artisan('uk-data:ann')->assertSuccessful();

        $this->assertSame([[1, []], [2, [20]]], array_map(static fn (array $entry): array => [$entry['ann_id'], $entry['also_used_for']], $this->file(10)['entries']));
        $this->assertSame([10], $this->file(20)['entries'][0]['also_used_for']);
        Storage::disk('local')->assertMissing('uk-data/ann/mal-30.json');
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API . '?anime=1/2');
    }

    public function test_only_chosen_anime_are_collected(): void
    {
        $this->fakeSite([[10, 1], [20, 1], [20, 2]]);

        $this->artisan('uk-data:ann --id=10')->assertSuccessful();

        $this->assertSame([20], $this->file(10)['entries'][0]['also_used_for']);
        Storage::disk('local')->assertMissing('uk-data/ann/mal-20.json');
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::API . '?anime=1');
    }

    public function test_saved_entries_are_not_requested_again(): void
    {
        $this->fakeSite([[10, 1]]);
        $this->artisan('uk-data:ann')->assertSuccessful();
        Http::assertSentCount(2);

        $this->artisan('uk-data:ann')->expectsOutputToContain('0 entries downloaded')->assertSuccessful();
        Http::assertSentCount(3);

        $this->artisan('uk-data:ann --refresh')->expectsOutputToContain('1 entries downloaded')->assertSuccessful();
        Http::assertSentCount(5);
    }

    public function test_wrong_options_are_rejected(): void
    {
        Http::preventStrayRequests();

        $this->artisan('uk-data:ann --id=abc')->assertExitCode(2);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sleep::fake();
    }

    private function entry(int $id): string
    {
        return "<anime id=\"{$id}\" type=\"TV\" name=\"Name {$id}\" generated-on=\"2026-12-28T08:17:43Z\"><info type=\"Main title\" lang=\"EN\">Name {$id}</info></anime>";
    }

    /**
     * @param list<array{int, int}> $links MAL and ANN identifiers
     * @param Closure(list<int>): mixed|null $answer A special answer for the requested identifiers
     */
    private function fakeSite(array $links, ?Closure $answer = null): void
    {
        foreach (array_unique(array_column($links, 0)) as $malId) {
            Anime::factory()->create(['mal_id' => $malId, 'title' => "Anime {$malId}"]);
        }

        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([
            self::WIKIDATA => Http::response(['results' => ['bindings' => array_map(static fn (array $link): array => ['mal' => ['value' => (string) $link[0]], 'ann' => ['value' => (string) $link[1]]], $links)]]),
            self::API . '*' => function (Request $request) use ($answer): mixed {
                $ids = array_map(intval(...), explode('/', explode('anime=', $request->url())[1]));

                return $answer?->__invoke($ids) ?? Http::response('<ann>' . implode('', array_map($this->entry(...), $ids)) . '</ann>');
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function file(int $malId): array
    {
        return json_decode((string) Storage::disk('local')->get("uk-data/ann/mal-{$malId}.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}
