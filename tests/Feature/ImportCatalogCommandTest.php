<?php

namespace Tests\Feature;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Models\Anime;
use App\Models\AnimeExternalId;
use App\Models\AnimeTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

class ImportCatalogCommandTest extends TestCase
{
    use RefreshDatabase;

    private const string FILE = 'offline-database/anime-offline-database.jsonl';

    public function test_adds_ukrainian_titles_once_and_keeps_known_ones(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['mal_id' => 20]);
        $anime->titles()->create(['title' => 'Наруто', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);
        $this->files([], [
            ['mal_id' => 20, 'anidb_id' => 239, 'titles' => ['Наруто', 'Нарутo: початок']],
            ['mal_id' => 404, 'anidb_id' => 1, 'titles' => ['Немає в каталозі']],
        ]);

        $this->artisan('import:catalog')->expectsOutputToContain('Ukrainian titles added: 1')->assertSuccessful();
        $this->artisan('import:catalog')->expectsOutputToContain('Ukrainian titles added: 0')->assertSuccessful();

        $this->assertEquals(
            ['Наруто' => AnimeTitleTypeEnum::Official, 'Нарутo: початок' => AnimeTitleTypeEnum::Syn],
            $anime->titles()->where('language', 'uk')->pluck('source', 'title')->all(),
        );
        $id = $anime->externalIds()->sole();
        $this->assertSame([AnimeExternalSiteEnum::AniDb, '239', ExternalIdSourceEnum::File], [$id->site, $id->external_id, $id->source]);
    }

    public function test_backticks_in_ukrainian_titles_become_apostrophes(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 32281]);
        $anime->titles()->create(['title' => 'Твоє ім’я', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);
        $this->files([$this->entry(32281)], [['mal_id' => 32281, 'anidb_id' => null, 'titles' => ['Твоє ім`я', 'Пам`ять', 'Пам’ять']]]);

        $this->artisan('import:catalog')->expectsOutputToContain('Ukrainian titles added: 1')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['Твоє ім’я', 'Пам’ять'], $anime->titles()->where('language', 'uk')->pluck('title')->all());
    }

    public function test_dry_run_changes_nothing_in_the_database(): void
    {
        $known = Anime::factory()->recentlySynced()->create(['mal_id' => 20, 'episode_count' => null]);
        $this->files([$this->entry(1), $this->entry(20)], [['mal_id' => 20, 'anidb_id' => 239, 'titles' => ['Наруто']]]);

        $this->artisan('import:catalog', ['--dry-run' => true])
            ->expectsOutputToContain('created: 1')
            ->expectsOutputToContain('updated: 1')
            ->expectsOutputToContain('Ukrainian titles added: 1')
            ->expectsOutputToContain('Nothing was saved')
            ->assertSuccessful();

        $this->assertDatabaseCount(Anime::class, 1);
        $this->assertNull($known->refresh()->episode_count);
        $this->assertDatabaseEmpty(AnimeExternalId::class);
        $this->assertDatabaseEmpty(AnimeTitle::class);
        $this->assertDatabaseEmpty('anime_season');
    }

    public function test_limit_counts_only_new_anime(): void
    {
        Anime::factory()->recentlySynced()->create(['mal_id' => 20]);
        $this->files([$this->entry(20), $this->entry(1), $this->entry(2)]);

        $this->artisan('import:catalog', ['--limit' => '1'])->assertSuccessful();

        $this->assertEqualsCanonicalizing([20, 1], Anime::query()->pluck('mal_id')->all());
        $this->artisan('import:catalog', ['--limit' => '0'])->assertExitCode(Command::INVALID);
    }

    public function test_lines_of_an_unexpected_shape_are_reported_with_their_numbers(): void
    {
        $this->files([
            $this->entry(1, ['sources' => 'https://myanimelist.net/anime/1']),
            $this->entry(2, ['title' => ['Anime 2']]),
            $this->entry(3, ['duration' => 'long']),
            '"text"',
            $this->entry(4),
        ]);

        $this->artisan('import:catalog')->assertFailed();

        $this->assertSame([2, 3, 5], array_column($this->report()['errors'], 'line'));
        $this->assertEqualsCanonicalizing([3, 4], Anime::query()->pluck('mal_id')->all());
    }

    public function test_missing_file_is_named(): void
    {
        Storage::fake('local');

        $this->artisan('import:catalog')->expectsOutputToContain('anime-offline-database.jsonl')->assertFailed();

        Storage::disk('local')->put(self::FILE, '{}');
        $this->artisan('import:catalog')->expectsOutputToContain('titles-uk.json')->assertFailed();
    }

    public function test_one_failure_does_not_stop_the_rest(): void
    {
        $this->files(['{"broken', $this->entry(1), $this->entry(2)]);
        Anime::creating(static fn (Anime $anime) => $anime->mal_id === 1 ? throw new RuntimeException('Disk is full') : null);

        $this->artisan('import:catalog')->expectsOutputToContain('errors: 2')->assertFailed();

        $this->assertSame([2], Anime::query()->pluck('mal_id')->all());
        $errors = $this->report()['errors'];
        $this->assertSame([2, 3], array_column($errors, 'line'));
        $this->assertSame('Disk is full', $errors[1]['message']);
    }

    public function test_report_lists_what_a_person_has_to_check(): void
    {
        Anime::factory()->create(['mal_id' => 5]);
        Anime::factory()->create(['mal_id' => 6])->delete();
        $this->files([
            $this->entry(1, ['sources' => ['https://myanimelist.net/anime/1', 'https://myanimelist.net/anime/2']]),
            $this->entry(5, ['tags' => ['hentai']]),
            $this->entry(6),
            $this->entry(7, ['status' => 'UNKNOWN']),
            $this->entry(8, ['tags' => ['hentai']]),
            $this->entry(9, ['sources' => []]),
            $this->entry(20, ['synonyms' => ['Зошит смерті', 'Наруто: їжа', 'Наруто: Відома', 'Вядзьмак і ён', 'Өлім дәптері', 'Naruto']]),
        ], [['mal_id' => 20, 'anidb_id' => null, 'titles' => ['Наруто: відома']]]);

        $this->artisan('import:catalog')
            ->expectsOutputToContain('several_mal_ids: 1')
            ->expectsOutputToContain('hentai_in_catalog: 1')
            ->expectsOutputToContain('deleted: 1')
            ->expectsOutputToContain('unknown_status: 1')
            ->expectsOutputToContain('hentai: 1')
            ->expectsOutputToContain('no_mal_id: 1')
            ->expectsOutputToContain('created: 1')
            ->assertSuccessful();

        $report = $this->report();
        $this->assertSame([['line' => 2, 'mal_ids' => [1, 2], 'title' => 'Anime 1']], $report['several_mal_ids']);
        $this->assertSame([5], $report['hentai_in_catalog'][0]['mal_ids']);
        $this->assertSame([6], $report['deleted'][0]['mal_ids']);
        $this->assertSame([7], $report['unknown_status'][0]['mal_ids']);
        $this->assertSame([], $report['errors']);
        $this->assertSame([
            ['mal_id' => 20, 'title' => 'Anime 20', 'candidate' => 'Зошит смерті'],
            ['mal_id' => 20, 'title' => 'Anime 20', 'candidate' => 'Наруто: їжа'],
        ], $report['ukrainian_title_candidates']);
    }

    public function test_shows_the_highest_id_before_the_import_and_can_be_repeated(): void
    {
        $last = Anime::factory()->recentlySynced()->create(['mal_id' => 99]);
        $this->files([$this->entry(1)]);

        $this->artisan('import:catalog')->expectsOutputToContain("Highest anime ID before the import: {$last->id}")->assertSuccessful();
        $links = DB::table('anime_season')->count();
        $this->artisan('import:catalog')->expectsOutputToContain('unchanged: 1')->assertSuccessful();

        $this->assertDatabaseCount(Anime::class, 2);
        $this->assertDatabaseCount(AnimeExternalId::class, 1);
        $this->assertDatabaseCount('anime_season', $links);
    }

    public function test_ukrainian_titles_are_not_added_to_hentai_even_after_the_limit(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['mal_id' => 368]);
        $this->files([$this->entry(1), $this->entry(2), $this->entry(368, ['tags' => ['hentai']])], [['mal_id' => 368, 'anidb_id' => 5, 'titles' => ['Назва']]]);

        $this->artisan('import:catalog', ['--limit' => '1'])->expectsOutputToContain('Ukrainian titles added: 0')->assertSuccessful();

        $this->assertFalse($anime->titles()->exists());
        $this->assertFalse($anime->externalIds()->exists());
        $this->assertSame([1, 368], Anime::query()->orderBy('mal_id')->pluck('mal_id')->all());
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function entry(int $malId, array $data = []): array
    {
        return [
            'sources' => ["https://myanimelist.net/anime/{$malId}", "https://kitsu.app/anime/{$malId}"],
            'title' => "Anime {$malId}",
            'type' => 'TV',
            'episodes' => 12,
            'status' => 'FINISHED',
            'animeSeason' => ['season' => 'FALL', 'year' => 2006],
            'picture' => "https://cdn.myanimelist.net/images/anime/1/{$malId}.jpg",
            'synonyms' => [],
            'tags' => [],
            ...$data,
        ];
    }

    /**
     * @param list<array<string, mixed>|string> $entries
     * @param list<array<string, mixed>> $titles
     */
    private function files(array $entries, array $titles = []): void
    {
        $lines = array_map(static fn (array|string $entry): string => is_string($entry) ? $entry : json_encode($entry, JSON_THROW_ON_ERROR), $entries);

        $disk = Storage::fake('local');
        $disk->put(self::FILE, implode("\n", ['{"lastUpdate":"2026-07-04"}', ...$lines]));
        $disk->put('anidb/titles-uk.json', json_encode($titles, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function report(): array
    {
        return json_decode((string) Storage::disk('local')->get('offline-database/report.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
