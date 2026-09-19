<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QueryIndexSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, array<int, string>}> */
    public static function expectedIndexes(): array
    {
        return [
            'activity log' => ['activity_log', ['activity_log_created_at_index']],
            'anime catalog' => ['animes', ['animes_deleted_at_popularity_index', 'animes_deleted_at_created_at_index']],
            'import log' => ['import_logs', ['import_logs_status_started_anime_index', 'import_logs_created_at_index']],
            'watchlists' => ['user_anime_lists', ['user_anime_lists_status_anime_id_index']],
            'media' => ['media', ['media_model_collection_model_id_index']],
            'main studio lookup' => ['anime_studio', ['anime_studio_studio_id_is_main_index']],
        ];
    }

    /** @return array<string, array{string, array<int, string>}> */
    public static function removedIndexes(): array
    {
        return [
            'anime licensor' => ['anime_licensor', ['anime_licensor_anime_id_index']],
            'anime person' => ['anime_person', ['anime_person_anime_id_index']],
            'anime producer' => ['anime_producer', ['anime_producer_anime_id_index', 'anime_producer_is_main_index']],
            'anime studio' => ['anime_studio', [
                'anime_studio_anime_id_index',
                'anime_studio_studio_id_index',
                'anime_studio_is_main_index',
            ]],
            'episodes' => ['episodes', ['episodes_anime_id_index']],
            'seasons' => ['seasons', ['seasons_is_current_index']],
            'import logs' => ['import_logs', ['import_logs_status_index']],
        ];
    }

    /** @param array<int, string> $expectedNames */
    #[DataProvider('expectedIndexes')]
    public function test_query_indexes_exist(string $table, array $expectedNames): void
    {
        $indexNames = collect(Schema::getIndexes($table))->pluck('name');

        foreach ($expectedNames as $expectedName) {
            $this->assertContains($expectedName, $indexNames, "Missing index {$expectedName} on {$table}");
        }
    }

    /** @param array<int, string> $removedNames */
    #[DataProvider('removedIndexes')]
    public function test_redundant_indexes_are_removed(string $table, array $removedNames): void
    {
        $indexNames = collect(Schema::getIndexes($table))->pluck('name');

        foreach ($removedNames as $removedName) {
            $this->assertNotContains($removedName, $indexNames, "Redundant index {$removedName} remains on {$table}");
        }
    }
}
