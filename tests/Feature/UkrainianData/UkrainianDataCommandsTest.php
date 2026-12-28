<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UkrainianDataCommandsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const GLASS_MOON = 'https://gwean-maslinka.kiev.ua';

    public function test_a_blocked_source_does_not_stop_the_others(): void
    {
        $this->prepare();
        $this->fakeSite([
            'https://toloka.to/*' => Http::response('', 403),
            'https://anitube.in.ua/*' => Http::response('', 429),
            ...$this->glassMoonResponses([$this->page(1, 'Назва / Name (2026)')]),
        ]);

        $this->artisan('uk-data:fetch')->assertFailed();

        Storage::disk('local')->assertExists('uk-data/anime/glassmoon-1.json');
        $this->assertStringContainsString('403', $this->file('report')['fetch']['toloka']['stopped']);
        $this->assertNull($this->file('report')['fetch']['glassmoon']['stopped']);
    }

    public function test_a_direct_refresh_keeps_the_data_of_the_listing_card(): void
    {
        $this->prepare();
        $this->fakeAniTube();
        $this->artisan('uk-data:fetch anitube')->assertSuccessful();

        $this->artisan('uk-data:fetch --id=anitube-1 --refresh')->expectsOutputToContain('1 downloaded')->assertSuccessful();

        $this->assertSame(3, $this->file('records/anitube-1')['subtitles'][0]['episodes_count']);
        $this->artisan('uk-data:fetch anitube')->expectsOutputToContain('0 downloaded, 1 unchanged')->assertSuccessful();
    }

    public function test_a_failed_page_is_reported_and_the_rest_is_collected(): void
    {
        $this->prepare();
        $this->fakeSite([
            'https://toloka.to/t1' => Http::response('<html>no topic</html>'),
            'https://toloka.to/t2' => Http::response($this->topic('Назва / Name (2026)')),
        ]);

        $this->artisan('uk-data:fetch toloka --id=1 --id=2')->expectsOutputToContain('1 downloaded, 0 unchanged, 1 failed')->assertSuccessful();

        $this->assertSame('toloka-1', $this->file('report')['fetch']['toloka']['errors'][0]['id']);
        Storage::disk('local')->assertExists('uk-data/records/toloka-2.json');
    }

    public function test_a_query_for_anitube_uses_collected_records(): void
    {
        $this->prepare();
        $this->fakeAniTube();

        $this->artisan('uk-data:fetch', ['source' => 'anitube', '--query' => 'name'])->expectsOutputToContain('Collect AniTube first')->assertSuccessful();
        Http::assertNothingSent();
        $this->artisan('uk-data:fetch anitube')->assertSuccessful();
        $this->artisan('uk-data:fetch', ['source' => 'anitube', '--query' => 'назва'])->expectsOutputToContain('anitube-1')->assertSuccessful();
    }

    public function test_a_query_searches_the_site(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Назва / Name (2026)')]);

        $this->artisan('uk-data:fetch', ['source' => 'glassmoon', '--query' => 'Name'])->expectsOutputToContain('glassmoon-1')->assertSuccessful();

        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'search=Name'));
    }

    public function test_a_site_that_keeps_failing_is_left_alone(): void
    {
        $this->prepare();
        $this->fakeSite(['https://toloka.to/*' => Http::response('', 500)]);

        $this->artisan('uk-data:fetch toloka ' . implode(' ', array_map(static fn (int $id): string => "--id={$id}", range(1, 9))))->assertFailed();

        Http::assertSentCount(10);
    }

    public function test_an_interrupted_save_is_finished_by_the_next_run(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Перша / One (2026)')]);
        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();
        $page = $this->file('pages/glassmoon-1');
        Storage::disk('local')->put('uk-data/pages/glassmoon-1.json', (string) json_encode([...$page, 'fetched_at' => '2027-01-01T00:00:00+00:00', 'html' => str_replace('Перша', 'Нова', $page['html'])]));

        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();

        $this->assertSame(['Нова'], $this->file('records/glassmoon-1')['titles_uk']);
    }

    public function test_an_override_survives_a_new_download(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Назва / Name (2026)')]);
        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();
        $this->override(['mal_id' => 5]);
        $this->fakeGlassMoon([$this->page(1, 'Нова назва / Name (2026)', modified: '2026-12-20T00:00:00')]);

        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();

        $this->assertSame('Нова назва', $this->file('anime/mal-5')['titles_uk'][0]['text']);
        $this->assertSame(['override_outdated'], array_column($this->file('report')['review'], 'code'));
        $this->assertSame(['glassmoon-1'], $this->file('report')['review'][0]['records']);
    }

    public function test_an_override_without_a_record_is_reported(): void
    {
        $this->prepare();
        $this->override([]);

        $this->artisan('uk-data:build')->assertSuccessful();

        $this->assertSame(['glassmoon-1'], $this->file('report')['unknown_overrides']);
    }

    public function test_build_works_offline_and_keeps_the_fetch_report(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Назва / Name (2026)')]);
        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();
        $this->override(['mal_id' => 5]);
        $this->fakeSite([]);

        $this->artisan('uk-data:build')->assertSuccessful();

        Http::assertNothingSent();
        Storage::disk('local')->assertExists('uk-data/anime/mal-5.json');
        Storage::disk('local')->assertMissing('uk-data/anime/glassmoon-1.json');
        $this->assertSame(1, $this->file('report')['fetch']['glassmoon']['downloaded']);
    }

    public function test_fetch_creates_every_file(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Назва / Test Name (2026)')]);
        Anime::factory()->create(['mal_id' => 7, 'title' => 'Test Name', 'type' => AnimeTypeEnum::TV, 'aired_from' => '2026-04-01']);

        $this->artisan('uk-data:fetch glassmoon')->expectsOutputToContain('glassmoon: 1 downloaded, 0 unchanged, 0 failed')->assertSuccessful();

        Storage::disk('local')->assertExists(['uk-data/pages/glassmoon-1.json', 'uk-data/records/glassmoon-1.json', 'uk-data/anime/mal-7.json']);
        $this->assertSame('database', $this->file('anime/mal-7')['mal_id_source']);
        $this->assertSame([1, 1, 1], [$this->file('report')['records']['glassmoon'], $this->file('report')['anime'], $this->file('report')['with_mal_id']]);
        $this->assertDatabaseCount('animes', 1);
    }

    public function test_one_page_is_fetched_by_its_identifier(): void
    {
        $this->prepare();
        $this->fakeSite(['https://toloka.to/t7' => Http::response($this->topic('Назва / Name (2026)'))]);

        $this->artisan('uk-data:fetch --id=toloka-7')->assertSuccessful();

        $this->assertSame(['Name'], $this->file('records/toloka-7')['titles_original']);
        Http::assertSentCount(1);
    }

    public function test_only_changed_pages_are_saved_again(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Перша / One (2026)'), $this->page(2, 'Друга / Two (2026)')]);
        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();

        $this->fakeGlassMoon([$this->page(1, 'Перша / One (2026)'), $this->page(2, 'Нова / Two (2026)', modified: '2026-12-20T00:00:00')]);
        $this->artisan('uk-data:fetch glassmoon')->expectsOutputToContain('1 downloaded, 1 unchanged')->assertSuccessful();

        $this->assertSame(['Нова'], $this->file('records/glassmoon-2')['titles_uk']);
        $this->artisan('uk-data:fetch glassmoon --refresh')->expectsOutputToContain('2 downloaded, 0 unchanged')->assertSuccessful();
    }

    public function test_pages_for_registered_visitors_are_skipped(): void
    {
        $this->prepare();
        $card = static fn (int $id): string => "<article class=\"story\"><h2><a href=\"https://anitube.in.ua/{$id}-nazva.html\">Назва</a></h2><span class=\"story_link\">Додано 3 СУБ (Команда)</span><div class=\"sub\">SUB</div></article>";
        $closed = Http::response('<div class="info">Увага! Виявлено помилку <b>Гості</b> не мають доступу для перегляду статей з цього розділу.</div>', 403);
        $responses = ['https://anitube.in.ua/anime/' => Http::response(implode('', array_map($card, range(1, 7))))];

        foreach (range(1, 6) as $id) {
            $responses["https://anitube.in.ua/{$id}-nazva.html"] = $closed;
        }

        $this->fakeSite([...$responses, 'https://anitube.in.ua/7-nazva.html' => Http::response('<h1 class="ft-title">Назва</h1><div class="story_c_r"><strong>Рік виходу аніме:</strong> 2026</div>')]);

        $this->artisan('uk-data:fetch anitube')->assertSuccessful();

        Storage::disk('local')->assertExists('uk-data/records/anitube-7.json');
        $fetch = $this->file('report')['fetch']['anitube'];
        $this->assertNull($fetch['stopped']);
        $this->assertCount(6, $fetch['errors']);
        $this->assertStringContainsString('registered', $fetch['errors'][0]['message']);
    }

    public function test_reparse_reads_the_saved_pages_again(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Назва / Name (2026)')]);
        $this->artisan('uk-data:fetch glassmoon')->assertSuccessful();
        Storage::disk('local')->delete('uk-data/records/glassmoon-1.json');
        $this->fakeSite([]);

        $this->artisan('uk-data:build --reparse')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(['Name'], $this->file('records/glassmoon-1')['titles_original']);
    }

    public function test_the_limit_counts_downloads_and_the_next_run_continues(): void
    {
        $this->prepare();
        $this->fakeGlassMoon([$this->page(1, 'Перша / One (2026)'), $this->page(2, 'Друга / Two (2026)'), $this->page(3, 'Третя / Three (2026)')]);

        $this->artisan('uk-data:fetch glassmoon --limit=1')->assertSuccessful();
        Storage::disk('local')->assertMissing('uk-data/records/glassmoon-2.json');
        $this->artisan('uk-data:fetch glassmoon --limit=1')->assertSuccessful();

        Storage::disk('local')->assertExists('uk-data/records/glassmoon-2.json');
        Storage::disk('local')->assertMissing('uk-data/records/glassmoon-3.json');
    }

    #[TestWith(['uk-data:fetch unknown'])]
    #[TestWith(['uk-data:fetch glassmoon --limit=0'])]
    #[TestWith(['uk-data:fetch glassmoon --limit=abc'])]
    #[TestWith(['uk-data:fetch --id=7'])]
    #[TestWith(['uk-data:fetch glassmoon --id=toloka-7'])]
    #[TestWith(['uk-data:fetch anitube --id=anitube-7'])]
    #[TestWith(['uk-data:fetch glassmoon --id=1 --query=x'])]
    public function test_wrong_input_is_rejected_without_requests(string $command): void
    {
        $this->prepare();
        $this->fakeSite([]);

        $this->artisan($command)->assertExitCode(2);

        Http::assertNothingSent();
    }

    private function fakeAniTube(): void
    {
        $url = 'https://anitube.in.ua/1-nazva.html';
        $this->fakeSite([
            'https://anitube.in.ua/anime/' => Http::response("<article class=\"story\"><h2><a href=\"{$url}\">Назва</a></h2><span class=\"story_link\">Додано 3 СУБ (Команда)</span><div class=\"sub\">SUB</div></article>"),
            $url => Http::response('<h1 class="ft-title">Назва</h1><div class="story_c_r"><strong>Рік виходу аніме:</strong> 2026</div><a class="pinterest-link" href="https://pinterest.com/?description=Назва / Name">P</a>'),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $pages
     */
    private function fakeGlassMoon(array $pages): void
    {
        $this->fakeSite($this->glassMoonResponses($pages));
    }

    /**
     * @param array<string, mixed> $responses
     */
    private function fakeSite(array $responses): void
    {
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    /**
     * @return array<string, mixed>
     */
    private function file(string $path): array
    {
        return json_decode((string) Storage::disk('local')->get("uk-data/{$path}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $pages
     *
     * @return array<string, mixed>
     */
    private function glassMoonResponses(array $pages): array
    {
        return [
            self::GLASS_MOON . '/wp-json/wp/v2/categories*' => Http::response([['id' => 97, 'slug' => 'all-anime'], ['id' => 113, 'slug' => 'anime-films']]),
            self::GLASS_MOON . '/wp-json/wp/v2/pages*' => Http::response($pages, 200, ['X-WP-TotalPages' => '1']),
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function override(array $fields): void
    {
        $hash = Storage::disk('local')->exists('uk-data/records/glassmoon-1.json') ? $this->file('records/glassmoon-1')['record_hash'] : 'x';
        Storage::disk('local')->put('uk-data/overrides/glassmoon-1.json', (string) json_encode(['record_hash' => $hash, 'fields' => (object) $fields]));
    }

    /**
     * @return array<string, mixed>
     */
    private function page(int $id, string $title, string $modified = '2026-12-14T06:26:12'): array
    {
        return [
            'id' => $id, 'slug' => "page-{$id}", 'link' => self::GLASS_MOON . "/page-{$id}", 'modified' => $modified,
            'title' => ['rendered' => $title], 'content' => ['rendered' => '<p>Кількість серій: 12</p>'], 'categories' => [97],
        ];
    }

    private function prepare(): void
    {
        Storage::fake('local');
        Sleep::fake();
    }

    private function topic(string $title): string
    {
        return "<h1><a class=\"maintitle\">{$title}</a></h1><span class=\"postbody\"><b>Сюжет:</b> Текст</span>";
    }
}
