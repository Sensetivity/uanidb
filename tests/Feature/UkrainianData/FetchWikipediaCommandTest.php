<?php

namespace Tests\Feature\UkrainianData;

use App\Models\Anime;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FetchWikipediaCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EN = 'https://en.wikipedia.org/wiki/Name';
    private const UK = 'https://uk.wikipedia.org/wiki/%D0%9D%D0%B0%D0%B7%D0%B2%D0%B0';
    private const WIKIDATA = 'https://query.wikidata.org/sparql';

    public function test_a_manual_link_replaces_the_link_of_wikidata(): void
    {
        $this->anime(10, 'Name');
        $this->anime(20, 'Name 2');
        $this->link(10, ['relation' => 'source']);
        $this->fakeSite([[10, 'anime', self::EN], [20, 'anime', self::EN]], [self::EN => $this->article('Name')]);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        $this->assertSame([['source', [20], 'Opening.']], array_map(static fn (array $article): array => [$article['relation'], $article['also_used_for'], $article['plot_opening']], $this->file(10)['articles']));
        $this->assertSame([10], $this->file(20)['articles'][0]['also_used_for']);
    }

    public function test_a_missing_article_does_not_stop_the_others(): void
    {
        $this->anime(10, 'Name');
        $this->fakeSite([[10, 'anime', self::EN], [10, 'anime', self::UK]], [self::EN => Http::response('', 404), self::UK => $this->article('Назва')]);

        $this->artisan('uk-data:wiki')->expectsOutputToContain('404')->assertSuccessful();

        $this->assertSame(['uk'], array_column($this->file(10)['articles'], 'language'));
    }

    #[TestWith([403])]
    #[TestWith([429])]
    public function test_a_refusal_stops_the_run(int $status): void
    {
        $this->anime(10, 'Name');
        $this->anime(20, 'Name 2');
        $this->fakeSite([[10, 'anime', self::EN], [20, 'anime', self::UK]], [self::EN => Http::response('', $status), self::UK => $this->article('Назва')]);

        $this->artisan('uk-data:wiki')->assertFailed();

        Http::assertSentCount(3);
        Storage::disk('local')->assertMissing('uk-data/wiki/mal-10.json');
    }

    public function test_a_shared_article_gives_episodes_only_from_a_known_place(): void
    {
        $this->anime(10, 'Part 1');
        $this->anime(20, 'Part 2');
        $this->anime(30, 'Part 3');
        $this->link(20, ['first_episode' => 2]);
        $this->link(30, ['first_episode' => 9]);
        $this->fakeSite([[10, 'anime', self::EN], [20, 'anime', self::EN], [30, 'anime', self::EN]], [self::EN => $this->article('Season', ['One' => 'A.', 'Two' => 'B.'], '')]);

        $this->artisan('uk-data:wiki')->expectsOutputToContain('No episode 9')->assertSuccessful();

        $this->assertSame([null, 'B.', null], array_map(fn (int $malId): ?string => $this->file($malId)['articles'][0]['plot_opening'], [10, 20, 30]));
        $this->assertSame([10, 30], $this->file(20)['articles'][0]['also_used_for']);
    }

    public function test_an_unexpected_wikidata_answer_is_an_error(): void
    {
        $this->anime(10, 'Name');
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([self::WIKIDATA => Http::response('<html>Maintenance</html>')]);

        $this->artisan('uk-data:wiki')->assertFailed();
    }

    public function test_an_unknown_part_is_reported_and_not_saved(): void
    {
        $this->anime(10, 'Name');
        $this->link(10, ['part' => 'The Third']);
        $this->fakeSite([], [self::EN => $this->article('Name', ['The First' => 'A.'])]);

        $this->artisan('uk-data:wiki')->expectsOutputToContain('The Third')->assertSuccessful();

        Storage::disk('local')->assertMissing('uk-data/wiki/mal-10.json');
    }

    public function test_articles_are_saved_for_each_anime(): void
    {
        $this->anime(10, 'Name');
        $this->anime(20, 'Name 2');
        $this->anime(30, 'Unknown');
        $this->fakeSite([[10, 'anime', self::EN], [10, 'source', self::EN], [10, 'franchise', self::UK], [20, 'anime', self::EN]], [self::EN => $this->article('Name'), self::UK => $this->article('Назва')]);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        $file = $this->file(10);
        $this->assertSame([10, 'Name'], [$file['mal_id'], $file['title']]);
        $this->assertSame([['en', 'anime', self::EN, [20]], ['uk', 'franchise', self::UK, []]], array_map(static fn (array $article): array => [$article['language'], $article['relation'], $article['url'], $article['also_used_for']], $file['articles']));
        $this->assertSame(['Name', 7, 'Intro.', 'Opening.', 'CC BY-SA 4.0'], [$file['articles'][0]['title'], $file['articles'][0]['revision'], $file['articles'][0]['intro'], $file['articles'][0]['plot_opening'], $file['articles'][0]['license']]);
        $this->assertSame([10], $this->file(20)['articles'][0]['also_used_for']);
        Storage::disk('local')->assertMissing('uk-data/wiki/mal-30.json');
        Http::assertSentCount(4);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::WIKIDATA && str_contains($request['query'], '"10" "20" "30"'));
    }

    public function test_films_of_one_article_get_their_own_plots(): void
    {
        $this->anime(10, 'Film 1');
        $this->anime(20, 'Film 2');
        $this->link(10, ['part' => 'The First']);
        $this->link(20, ['part' => 'The Second']);
        $this->fakeSite([], [self::EN => $this->article('Name', ['The First' => 'A. B. C. End.', 'The Second' => 'D. E. F. End.'])]);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        [$first, $second] = [$this->file(10)['articles'][0], $this->file(20)['articles'][0]];
        $this->assertSame(['A. B. C.', 'D. E. F.'], [$first['plot_opening'], $second['plot_opening']]);
        $this->assertSame([['heading' => 'The First', 'text' => 'A. B. C. End.']], $first['plot']);
        $this->assertSame([[], []], [$first['also_used_for'], $second['also_used_for']]);
        $this->assertArrayNotHasKey('parts', $first);
        Http::assertSentCount(3);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        $this->assertSame('D. E. F.', $this->file(20)['articles'][0]['plot_opening']);
        Http::assertSentCount(5);
    }

    public function test_only_chosen_anime_are_collected(): void
    {
        $this->anime(10, 'Name');
        $this->anime(20, 'Name 2');
        $this->fakeSite([[10, 'anime', self::EN], [10, 'source', self::UK], [20, 'anime', self::EN]], [self::EN => $this->article('Name')]);

        $this->artisan('uk-data:wiki --id=20')->assertSuccessful();

        $this->assertSame([10], $this->file(20)['articles'][0]['also_used_for']);
        Storage::disk('local')->assertMissing('uk-data/wiki/mal-10.json');
        Http::assertSentCount(3);
    }

    public function test_saved_articles_are_not_downloaded_again(): void
    {
        $this->anime(10, 'Name');
        $this->fakeSite([[10, 'anime', self::EN]], [self::EN => $this->article('Old')]);
        $this->artisan('uk-data:wiki')->assertSuccessful();

        $this->fakeSite([[10, 'anime', self::EN]], [self::EN => $this->article('New')]);
        $this->artisan('uk-data:wiki')->assertSuccessful();
        $this->assertSame('Old', $this->file(10)['articles'][0]['title']);

        $this->artisan('uk-data:wiki --refresh')->assertSuccessful();
        $this->assertSame('New', $this->file(10)['articles'][0]['title']);
    }

    public function test_the_first_episodes_replace_a_missing_plot(): void
    {
        $episodes = ['One' => 'A. B. C. End.', 'Two' => 'D.', 'Three' => 'E.', 'Four' => 'F.'];
        $this->anime(10, 'Season');
        $this->anime(20, 'Film of the series');
        $this->fakeSite([[10, 'anime', self::EN], [20, 'franchise', self::EN]], [self::EN => $this->article('Season', $episodes, '')]);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        $article = $this->file(10)['articles'][0];
        $this->assertSame("A. B. C.\nD.\nE.", $article['plot_opening']);
        $this->assertSame('episodes', $article['plot_from']);
        $this->assertSame(['One', 'Two', 'Three', 'Four'], array_column($article['plot'], 'heading'));
        $this->assertNull($this->file(20)['articles'][0]['plot_opening']);

        $this->artisan('uk-data:wiki')->assertSuccessful();

        $this->assertSame($article['plot_opening'], $this->file(10)['articles'][0]['plot_opening']);
        $this->assertNull($this->file(20)['articles'][0]['plot_opening']);
    }

    #[TestWith(['--id=abc'])]
    #[TestWith(['--limit=0'])]
    public function test_wrong_options_are_rejected(string $option): void
    {
        Http::preventStrayRequests();

        $this->artisan("uk-data:wiki {$option}")->assertExitCode(2);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sleep::fake();
    }

    private function anime(int $malId, string $title): void
    {
        Anime::factory()->create(['mal_id' => $malId, 'title' => $title]);
    }

    /**
     * @param array<string, string> $films Plots by title
     */
    private function article(string $title, array $films = [], string $plot = '<h2>Plot</h2><p>Opening.</p>'): string
    {
        $rows = implode('', array_map(
            static fn (string $film, string $summary): string => "<tr><td class=\"summary\">\"{$film}\"</td></tr><tr class=\"expand-child\"><td class=\"description\">{$summary}</td></tr>",
            array_keys($films),
            $films,
        ));

        return "<script>{\"wgRevisionId\":7,\"dateModified\":\"2026-08-05T23:26:13Z\"}</script><h1 id=\"firstHeading\">{$title}</h1><div id=\"mw-content-text\"><div class=\"mw-parser-output\"><p>Intro.</p>{$plot}<table class=\"wikiepisodetable\">{$rows}</table></div></div>";
    }

    /**
     * @param list<array{int, string, string}> $links
     * @param array<string, mixed> $pages
     */
    private function fakeSite(array $links, array $pages): void
    {
        $answer = static fn (bool $isAnime) => Http::response(['results' => ['bindings' => array_values(array_map(
            static fn (array $link): array => [
                'mal' => ['value' => (string) $link[0]],
                ...($isAnime ? [] : ['isSource' => ['value' => $link[1] === 'source' ? 'true' : 'false']]),
                str_contains($link[2], '//uk.') ? 'uk' : 'en' => ['value' => $link[2]],
            ],
            array_filter($links, static fn (array $link): bool => ($link[1] === 'anime') === $isAnime),
        ))]]);
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([self::WIKIDATA => static fn (Request $request) => $answer(! str_contains($request['query'], '?isSource')), ...array_map(static fn (mixed $page) => is_string($page) ? Http::response($page) : $page, $pages)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function file(int $malId): array
    {
        return json_decode((string) Storage::disk('local')->get("uk-data/wiki/mal-{$malId}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, int|string> $article
     */
    private function link(int $malId, array $article): void
    {
        Storage::disk('local')->put("uk-data/wiki-links/mal-{$malId}.json", (string) json_encode(['articles' => [$article + ['language' => 'en', 'relation' => 'anime', 'url' => self::EN]]]));
    }
}
