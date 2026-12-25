<?php

namespace Tests\Feature\Database;

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportIdentityConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_non_null_mal_id_is_rejected(): void
    {
        Character::factory()->create(['mal_id' => 12001, 'name' => 'First Character']);

        $this->expectException(QueryException::class);

        Character::factory()->create(['mal_id' => 12001, 'name' => 'Second Character']);
    }

    public function test_external_link_url_is_unique_per_anime(): void
    {
        [$first, $second] = Anime::factory()->count(2)->create();
        $link = ['name' => 'Wikipedia', 'url' => 'https://ja.wikipedia.org/wiki/' . str_repeat('a', 300)];
        $first->externalLinks()->create($link);
        $second->externalLinks()->create($link);

        $this->expectException(QueryException::class);

        $first->externalLinks()->create($link);
    }

    /** @param array<int, string> $columns */
    #[DataProvider('uniqueIndexes')]
    public function test_import_identity_has_unique_database_constraint(string $table, array $columns): void
    {
        $matches = collect(Schema::getIndexes($table))->contains(
            fn (array $index): bool => $index['unique'] === true && $index['columns'] === $columns,
        );

        $this->assertTrue($matches, "Missing unique index on {$table} (" . implode(', ', $columns) . ')');
    }

    public function test_multiple_null_mal_ids_are_allowed(): void
    {
        Character::factory()->create(['mal_id' => null]);
        Character::factory()->create(['mal_id' => null]);

        $this->assertSame(2, Character::withTrashed()->whereNull('mal_id')->count());
    }

    /** @return array<string, array{string, array<int, string>}> */
    public static function uniqueIndexes(): array
    {
        return [
            'character MAL id' => ['characters', ['mal_id']],
            'person MAL id' => ['people', ['mal_id']],
            'studio MAL id' => ['studios', ['mal_id']],
            'genre MAL title' => ['genres', ['mal_title']],
            'theme MAL title' => ['themes', ['mal_title']],
            'promotion URL per anime' => ['promotion_videos', ['anime_id', 'video_url']],
        ];
    }
}
