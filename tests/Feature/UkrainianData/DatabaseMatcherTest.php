<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use App\Models\AnimeTitle;
use App\Services\UkrainianData\DatabaseMatcher;
use App\Services\UkrainianData\Dto\AnimeEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseMatcherTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function mismatches(): array
    {
        return [
            'another year' => [['year' => 2020]],
            'unknown year' => [['year' => null]],
            'another type' => [['type' => AnimeTypeEnum::MOVIE]],
            'another title' => [['titlesOriginal' => ['Test Names']]],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('mismatches')]
    public function test_a_doubtful_match_gives_nothing(array $fields): void
    {
        $this->anime(7, 'Test Name');

        $entry = app(DatabaseMatcher::class)->match([$this->entry(...$fields)])[0];

        $this->assertSame([null, null, 'toloka-1'], [$entry->malId, $entry->malIdSource, $entry->key]);
    }

    public function test_a_single_match_gives_the_mal_id(): void
    {
        $this->anime(7, 'Test Name');
        $other = new AnimeEntry('toloka-2', possibleMatches: [['key' => 'toloka-1', 'reason' => 'similar_title']]);

        [$entry, $other] = app(DatabaseMatcher::class)->match([$this->entry(), $other]);

        $this->assertSame([7, 'database', 'mal-7'], [$entry->malId, $entry->malIdSource, $entry->key]);
        $this->assertSame('mal-7', $other->possibleMatches[0]['key']);
        $this->assertDatabaseCount('animes', 1);
    }

    public function test_a_taken_mal_id_is_not_given_twice(): void
    {
        $this->anime(7, 'Test Name');

        $entries = app(DatabaseMatcher::class)->match([$this->entry(), new AnimeEntry('mal-7', malId: 7, malIdSource: 'record')]);

        $this->assertNull($entries[0]->malId);
        $this->assertSame([['key' => 'mal-7', 'reason' => 'database_candidate']], $entries[0]->possibleMatches);
    }

    public function test_an_alternative_title_is_enough(): void
    {
        $anime = $this->anime(7, 'English Name');
        AnimeTitle::query()->create(['anime_id' => $anime->id, 'title' => 'Test Name', 'language' => 'ja', 'source' => AnimeTitleTypeEnum::cases()[0]]);

        $this->assertSame(7, app(DatabaseMatcher::class)->match([$this->entry()])[0]->malId);
    }

    public function test_several_candidates_are_only_possible_matches(): void
    {
        $this->anime(7, 'Test Name');
        $this->anime(8, 'Test: Name');

        $entry = app(DatabaseMatcher::class)->match([$this->entry()])[0];

        $this->assertNull($entry->malId);
        $this->assertSame([['key' => 'mal-7', 'reason' => 'database_candidate'], ['key' => 'mal-8', 'reason' => 'database_candidate']], $entry->possibleMatches);
    }

    public function test_the_season_in_the_title_is_compared(): void
    {
        $this->anime(7, 'Test Name');
        $this->anime(8, 'Test Name 2nd Season');

        $this->assertSame(8, app(DatabaseMatcher::class)->match([$this->entry(season: 2)])[0]->malId);
    }

    public function test_two_entries_never_share_one_database_anime(): void
    {
        $this->anime(7, 'Test Name');

        $entries = app(DatabaseMatcher::class)->match([$this->entry(), $this->entry(key: 'toloka-2')]);

        $this->assertSame([null, null], [$entries[0]->malId, $entries[1]->malId]);
        $this->assertSame([['key' => 'toloka-2', 'reason' => 'database_candidate']], $entries[0]->possibleMatches);
        $this->assertSame([['key' => 'toloka-1', 'reason' => 'database_candidate']], $entries[1]->possibleMatches);
    }

    private function anime(int $malId, string $title): Anime
    {
        return Anime::factory()->create(['mal_id' => $malId, 'title' => $title, 'type' => AnimeTypeEnum::TV, 'aired_from' => '2026-04-01']);
    }

    private function entry(mixed ...$fields): AnimeEntry
    {
        return new AnimeEntry(...['key' => 'toloka-1', 'type' => AnimeTypeEnum::TV, 'year' => 2026, 'titlesOriginal' => ['Test Name'], ...$fields]);
    }
}
