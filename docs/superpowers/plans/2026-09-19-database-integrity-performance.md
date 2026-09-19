# Database Integrity and Performance Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make deletion behavior explicit, make imports idempotent under stable upstream identities, control diagnostic-table growth, and align indexes with current application queries without breaking the SQLite test suite.

**Architecture:** `BaseModel` becomes neutral and each recoverable domain model opts into Laravel soft deletion. Forward-only Schema Builder migrations add missing soft-delete columns, integrity constraints, and query-driven indexes; import processors restore matching trashed identities and hard-replace promotion videos. Query code remains Eloquent/Query Builder based and database-portable.

**Tech Stack:** PHP 8.4, Laravel 13.32, Eloquent, MySQL 8.0.43, SQLite in-memory tests, PHPUnit 13.3, Laravel Telescope 5.24.

**Spec:** `docs/superpowers/specs/2026-09-19-database-integrity-performance-design.md`

## Global Constraints

- Production database behavior must remain compatible with MySQL 8.0.43.
- The complete PHPUnit suite must run with `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`.
- Use Laravel Schema Builder and Eloquent; add no MySQL-specific dashboard SQL.
- Do not modify deployed historical migrations; create forward-only migrations.
- Add no dependency and no new top-level application directory.
- Run `vendor/bin/pint --dirty --format agent` after PHP changes.
- Preserve all unrelated working-tree changes.

## Review Focus

- A hard-deleting `UserAnimeList` must be re-creatable under the same `(user_id, anime_id)` key; Task 1 tests the full delete/re-create cycle.
- A repeated promotion-video replacement must leave no hidden historical rows and no duplicate URL; Task 1 tests physical deletion and replacement.
- Re-importing a trashed upstream identity must restore the same row rather than collide with the unique key; Task 2 tests characters, people, and studios.
- Every index migration must migrate from scratch and roll back under SQLite; Tasks 3 and 4 test schema metadata and Task 6 runs a fresh migration cycle.
- Year boundaries must include January 1 and December 31 without a database date function; Task 5 tests values and query shape.

---

### Task 1: Make deletion semantics explicit

**Files:**
- Create: `tests/Feature/Models/ModelDeletionSemanticsTest.php`
- Create: `database/migrations/2026_09_19_000001_add_soft_deletes_to_comments_and_reviews.php`
- Modify: `app/Models/BaseModel.php`
- Modify: `app/Models/Anime.php`
- Modify: `app/Models/Character.php`
- Modify: `app/Models/Comment.php`
- Modify: `app/Models/Episode.php`
- Modify: `app/Models/Person.php`
- Modify: `app/Models/Review.php`
- Modify: `app/Models/Season.php`
- Modify: `app/Models/Studio.php`
- Modify: `app/Models/UserAnimeList.php`
- Modify: `app/Models/PromotionVideo.php`
- Modify: `tests/Feature/PromotionVideoProcessorTest.php`

**Interfaces:**
- Produces: explicit `SoftDeletes` usage only on `Anime`, `Character`, `Comment`, `Episode`, `Person`, `Review`, `Season`, and `Studio`.
- Produces: hard-delete behavior for `UserAnimeList` and `PromotionVideo`.

- [ ] **Step 1: Generate the feature test shell**

Run:

```powershell
docker compose exec -T app php artisan make:test --phpunit Models/ModelDeletionSemanticsTest --no-interaction
```

- [ ] **Step 2: Write failing deletion-semantic tests**

Use `RefreshDatabase`. Create a real user and anime, then add tests with these behaviors:

```php
public function test_comment_delete_is_recoverable(): void
{
    $user = User::factory()->create();
    $anime = Anime::factory()->create();
    $comment = Comment::query()->create([
        'user_id' => $user->id,
        'commentable_id' => $anime->id,
        'commentable_type' => $anime->getMorphClass(),
        'content' => 'Recoverable comment',
    ]);

    $comment->delete();

    $this->assertSoftDeleted($comment);
    $this->assertSame($comment->id, Comment::withTrashed()->sole()->id);
}

public function test_review_delete_is_recoverable(): void
{
    $user = User::factory()->create();
    $anime = Anime::factory()->create();
    $review = Review::query()->create([
        'user_id' => $user->id,
        'reviewable_id' => $anime->id,
        'reviewable_type' => $anime->getMorphClass(),
        'content' => 'Recoverable review',
    ]);

    $review->delete();

    $this->assertSoftDeleted($review);
    $this->assertSame($review->id, Review::withTrashed()->sole()->id);
}

public function test_watchlist_delete_is_physical_and_allows_recreation(): void
{
    $user = User::factory()->create();
    $anime = Anime::factory()->create();
    $entry = UserAnimeList::factory()->create([
        'user_id' => $user->id,
        'anime_id' => $anime->id,
    ]);

    $entry->delete();

    $this->assertDatabaseMissing('user_anime_lists', ['id' => $entry->id]);
    $replacement = UserAnimeList::factory()->create([
        'user_id' => $user->id,
        'anime_id' => $anime->id,
    ]);
    $this->assertModelExists($replacement);
}
```

Update `PromotionVideoProcessorTest::test_clear_deletes_promotion_videos()` to save the video ID and assert `assertDatabaseMissing('promotion_videos', ['id' => $id])`. Add a replacement-cycle test that calls `clear()`, calls `sync()` with the same URL, and asserts one physical row through `DB::table('promotion_videos')->where('anime_id', $anime->id)->count()`.

- [ ] **Step 3: Run the tests and verify the expected failures**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Models/ModelDeletionSemanticsTest.php tests/Feature/PromotionVideoProcessorTest.php
```

Expected: failures caused by missing `comments.deleted_at`, `reviews.deleted_at`, and inherited soft deletion on `user_anime_lists` / `promotion_videos`.

- [ ] **Step 4: Generate and implement the soft-delete column migration**

Run:

```powershell
docker compose exec -T app php artisan make:migration add_soft_deletes_to_comments_and_reviews --no-interaction
```

Verify the generated file is the only migration with that suffix, then rename it to the planned path `database/migrations/2026_09_19_000001_add_soft_deletes_to_comments_and_reviews.php` before editing.

Implement:

```php
public function up(): void
{
    Schema::table('comments', fn (Blueprint $table) => $table->softDeletes());
    Schema::table('reviews', fn (Blueprint $table) => $table->softDeletes());
}

public function down(): void
{
    Schema::table('reviews', fn (Blueprint $table) => $table->dropSoftDeletes());
    Schema::table('comments', fn (Blueprint $table) => $table->dropSoftDeletes());
}
```

Use the generated timestamped filename; do not rename an Artisan-generated migration if another migration is created concurrently.

- [ ] **Step 5: Move soft deletion out of `BaseModel`**

Remove the trait import and `use SoftDeletes` from `BaseModel`. Add:

```php
use Illuminate\Database\Eloquent\SoftDeletes;
```

and:

```php
use SoftDeletes;
```

to `Anime`, `Character`, `Comment`, `Episode`, `Person`, `Review`, `Season`, and `Studio`. Do not add it to `UserAnimeList` or `PromotionVideo`. Remove stale `deleted_at` PHPDoc properties from those two hard-deleting models.

- [ ] **Step 6: Run the deletion tests and existing Filament soft-delete coverage**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Models/ModelDeletionSemanticsTest.php tests/Feature/PromotionVideoProcessorTest.php tests/Feature/Filament/SoftDeleteUxTest.php
```

Expected: all tests pass.

- [ ] **Step 7: Commit the explicit deletion semantics**

```powershell
git add -- app/Models database/migrations tests/Feature/Models/ModelDeletionSemanticsTest.php tests/Feature/PromotionVideoProcessorTest.php
git commit -m "fix: define model deletion semantics"
```

### Task 2: Restore soft-deleted imported identities

**Files:**
- Modify: `tests/Feature/CharacterProcessorTest.php`
- Modify: `tests/Feature/StaffProcessorTest.php`
- Modify: `tests/Feature/CompanyProcessorTest.php`
- Modify: `tests/Feature/ImportStudiosCommandTest.php`
- Modify: `app/Services/AnimeImport/Processors/CharacterProcessor.php`
- Modify: `app/Services/AnimeImport/Processors/StaffProcessor.php`
- Modify: `app/Services/AnimeImport/Processors/CompanyProcessor.php`
- Modify: `app/Console/Commands/Imports/ImportStudios.php`

**Interfaces:**
- Consumes: explicit soft deletion from Task 1.
- Produces: every import lookup by character/person/studio `mal_id` includes trashed rows and restores a matched identity.

- [ ] **Step 1: Add failing processor restoration tests**

In each existing processor test, create and delete an identity, remember its ID, sync a DTO with the same `mal_id`, and assert the same row is restored and updated:

```php
$character = Character::factory()->create(['mal_id' => 5001, 'name' => 'Old Name']);
$character->delete();

(new CharacterProcessor())->sync($anime, $this->makeDto([
    new CharacterDto(malId: 5001, name: 'Restored Name', role: CharacterRoleEnum::Main),
]));

$restored = Character::query()->where('mal_id', 5001)->sole();
$this->assertSame($character->id, $restored->id);
$this->assertSame('Restored Name', $restored->name);
```

Use the equivalent `PersonDto` and `MalEntryDto` cases for `StaffProcessorTest` and `CompanyProcessorTest`. In `ImportStudiosCommandTest`, import a JSON studio whose `mal_id` belongs to a trashed studio and assert the original ID is restored.

- [ ] **Step 2: Run restoration tests and verify they fail by creating or selecting the wrong row**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/CharacterProcessorTest.php tests/Feature/StaffProcessorTest.php tests/Feature/CompanyProcessorTest.php tests/Feature/ImportStudiosCommandTest.php
```

Expected: the new restoration cases fail because current `query()` lookups exclude trashed rows.

- [ ] **Step 3: Include trashed identities and restore matches**

At every affected lookup use this shape:

```php
$person = Person::query()
    ->withTrashed()
    ->updateOrCreate(
        ['mal_id' => $personDto->malId],
        ['name' => $personDto->name, 'source_image_url' => $personDto->imageUrl],
    );

if ($person->trashed()) {
    $person->restore();
}
```

Apply the same pattern to characters and the studio import command. For `CompanyProcessor`, use `withTrashed()->firstOrCreate(...)`, then restore when trashed. Preserve current pivot construction and timestamps.

- [ ] **Step 4: Run all affected import tests**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/CharacterProcessorTest.php tests/Feature/StaffProcessorTest.php tests/Feature/CompanyProcessorTest.php tests/Feature/ImportStudiosCommandTest.php
```

Expected: all tests pass with no duplicate identities.

- [ ] **Step 5: Commit restoration behavior**

```powershell
git add -- app/Services/AnimeImport/Processors app/Console/Commands/Imports/ImportStudios.php tests/Feature/CharacterProcessorTest.php tests/Feature/StaffProcessorTest.php tests/Feature/CompanyProcessorTest.php tests/Feature/ImportStudiosCommandTest.php
git commit -m "fix: restore imported catalog identities"
```

### Task 3: Enforce stable import identities

**Files:**
- Create: `tests/Feature/Database/ImportIdentityConstraintsTest.php`
- Create: `database/migrations/2026_09_19_000002_add_import_identity_constraints.php`

**Interfaces:**
- Consumes: restore-aware import behavior from Task 2.
- Produces: database-level uniqueness for upstream identities and imported child URLs.

- [ ] **Step 1: Generate the constraint test**

Run:

```powershell
docker compose exec -T app php artisan make:test --phpunit Database/ImportIdentityConstraintsTest --no-interaction
```

- [ ] **Step 2: Add failing unique-index tests**

Use `RefreshDatabase` and `Schema::getIndexes()` to assert a unique index exists for each ordered column list:

```php
#[DataProvider('uniqueIndexes')]
public function test_import_identity_has_unique_database_constraint(string $table, array $columns): void
{
    $matches = collect(Schema::getIndexes($table))->contains(
        fn (array $index): bool => $index['unique'] === true && $index['columns'] === $columns,
    );

    $this->assertTrue($matches, "Missing unique index on {$table} (".implode(', ', $columns).')');
}

public static function uniqueIndexes(): array
{
    return [
        'character MAL id' => ['characters', ['mal_id']],
        'person MAL id' => ['people', ['mal_id']],
        'studio MAL id' => ['studios', ['mal_id']],
        'genre MAL title' => ['genres', ['mal_title']],
        'theme MAL title' => ['themes', ['mal_title']],
        'external link URL per anime' => ['anime_external_links', ['anime_id', 'url']],
        'promotion URL per anime' => ['promotion_videos', ['anime_id', 'video_url']],
    ];
}
```

Add one behavioral test that inserts two different character names with the same non-null `mal_id` and expects `QueryException`. Add a nullable case inserting two characters with `mal_id = null` and assert both rows exist.

- [ ] **Step 3: Run the test and verify missing constraints fail**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Database/ImportIdentityConstraintsTest.php
```

Expected: the metadata cases fail for all new constraints.

- [ ] **Step 4: Generate and implement the integrity migration**

Run:

```powershell
docker compose exec -T app php artisan make:migration add_import_identity_constraints --no-interaction
```

Verify the generated file is the only migration with that suffix, then rename it to `database/migrations/2026_09_19_000002_add_import_identity_constraints.php` before editing.

In `up()`:

```php
Schema::table('characters', function (Blueprint $table): void {
    $table->dropIndex('characters_mal_id_index');
    $table->unique('mal_id', 'characters_mal_id_unique');
});
```

Repeat for `people` and `studios`. Add named unique indexes for `genres.mal_title`, `themes.mal_title`, `anime_external_links(anime_id, url)`, and `promotion_videos(anime_id, video_url)`. Drop `anime_external_links_anime_id_index` and `promotion_videos_anime_id_index` because their new unique indexes preserve `anime_id` as the leading column.

In `down()`, reverse the operations in child-to-parent-safe order: drop the new unique indexes, restore the old standalone indexes, then restore the three non-unique `mal_id` indexes.

- [ ] **Step 5: Run the integrity tests on SQLite**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Database/ImportIdentityConstraintsTest.php tests/Feature/CharacterProcessorTest.php tests/Feature/StaffProcessorTest.php tests/Feature/CompanyProcessorTest.php tests/Feature/PromotionVideoProcessorTest.php
```

Expected: all tests pass.

- [ ] **Step 6: Commit integrity constraints**

```powershell
git add -- database/migrations tests/Feature/Database/ImportIdentityConstraintsTest.php
git commit -m "feat: enforce import identity constraints"
```

### Task 4: Align indexes with current queries

**Files:**
- Create: `tests/Feature/Database/QueryIndexSchemaTest.php`
- Create: `database/migrations/2026_09_19_000003_optimize_query_indexes.php`

**Interfaces:**
- Produces: named indexes matching current filter and ordering patterns, with redundant indexes removed.

- [ ] **Step 1: Generate and write the failing schema test**

Run:

```powershell
docker compose exec -T app php artisan make:test --phpunit Database/QueryIndexSchemaTest --no-interaction
```

Use `Schema::getIndexes()` and literal names to assert the following indexes exist:

```php
[
    'activity_log' => ['activity_log_created_at_index'],
    'animes' => ['animes_deleted_at_popularity_index', 'animes_deleted_at_created_at_index'],
    'import_logs' => ['import_logs_status_started_anime_index', 'import_logs_created_at_index'],
    'user_anime_lists' => ['user_anime_lists_status_anime_id_index'],
    'media' => ['media_model_collection_model_id_index'],
    'anime_studio' => ['anime_studio_studio_id_is_main_index'],
]
```

Assert these names are absent:

```php
[
    'anime_licensor_anime_id_index',
    'anime_person_anime_id_index',
    'anime_producer_anime_id_index',
    'anime_studio_anime_id_index',
    'anime_studio_studio_id_index',
    'anime_studio_is_main_index',
    'episodes_anime_id_index',
    'seasons_is_current_index',
    'anime_producer_is_main_index',
    'import_logs_status_index',
]
```

- [ ] **Step 2: Run the schema test and verify it fails on the current index set**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Database/QueryIndexSchemaTest.php
```

Expected: failures report missing new indexes and present redundant indexes.

- [ ] **Step 3: Generate and implement the query-index migration**

Run:

```powershell
docker compose exec -T app php artisan make:migration optimize_query_indexes --no-interaction
```

Verify the generated file is the only migration with that suffix, then rename it to `database/migrations/2026_09_19_000003_optimize_query_indexes.php` before editing.

Use named Schema Builder operations. Representative additions:

```php
Schema::table('animes', function (Blueprint $table): void {
    $table->index(['deleted_at', 'popularity'], 'animes_deleted_at_popularity_index');
    $table->index(['deleted_at', 'created_at'], 'animes_deleted_at_created_at_index');
});

Schema::table('import_logs', function (Blueprint $table): void {
    $table->dropIndex('import_logs_status_index');
    $table->index(['status', 'started_at', 'anime_id'], 'import_logs_status_started_anime_index');
    $table->index('created_at', 'import_logs_created_at_index');
});
```

Implement every add/drop listed in the test. In `down()`, drop all new indexes and restore every removed index with its original ordered columns.

- [ ] **Step 4: Verify the schema on SQLite**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Database/QueryIndexSchemaTest.php tests/Feature/Services/DataSyncSchedulerTest.php tests/Feature/Filament/ActivityLogResourceTest.php tests/Feature/Filament/ImportLogResourceTest.php
```

Expected: all tests pass.

- [ ] **Step 5: Commit query indexes**

```powershell
git add -- database/migrations tests/Feature/Database/QueryIndexSchemaTest.php
git commit -m "perf: align database indexes with queries"
```

### Task 5: Make year filtering portable and schedule Telescope retention

**Files:**
- Modify: `tests/Feature/Livewire/AnimeIndexTest.php`
- Create: `tests/Feature/Console/TelescopeScheduleTest.php`
- Modify: `app/Models/Builders/AnimeBuilder.php`
- Modify: `routes/console.php`

**Interfaces:**
- Produces: `AnimeBuilder::byYearRange(?int $from, ?int $to): self` with literal date boundaries.
- Produces: one daily scheduled `telescope:prune --hours=48` event.

- [ ] **Step 1: Add failing year-boundary and query-shape tests**

Extend `AnimeIndexTest` with records at `2019-12-31`, `2020-01-01`, `2024-12-31`, and `2025-01-01`. Set `yearFrom = 2020` and `yearTo = 2024`; assert only the two boundary records are rendered.

Add a query-shape test:

```php
public function test_year_range_uses_sargable_date_comparisons(): void
{
    $query = Anime::query()->byYearRange(2020, 2024);

    $this->assertStringNotContainsString('strftime', strtolower($query->toSql()));
    $this->assertSame(['2020-01-01', '2025-01-01'], $query->getBindings());
}
```

- [ ] **Step 2: Run the year tests and verify the query-shape test fails**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Livewire/AnimeIndexTest.php
```

Expected: the boundary behavior passes, while the query-shape assertion fails because SQLite compiles `whereYear()` using a date function.

- [ ] **Step 3: Replace `whereYear()` with literal date boundaries**

Implement:

```php
public function byYearRange(?int $from = null, ?int $to = null): self
{
    return $this
        ->when($from, fn (self $query) => $query->where('aired_from', '>=', "{$from}-01-01"))
        ->when($to, fn (self $query) => $query->where('aired_from', '<', ($to + 1).'-01-01'));
}
```

The upper bound is exclusive because Eloquent date casts are stored as timestamp strings by SQLite; comparing them to `<= YYYY-12-31` would exclude midnight on the final day while MySQL `DATE` would include it.

- [ ] **Step 4: Generate and write the failing schedule test**

Run:

```powershell
docker compose exec -T app php artisan make:test --phpunit Console/TelescopeScheduleTest --no-interaction
```

Resolve `Illuminate\Console\Scheduling\Schedule` from the container, inspect its events, and assert exactly one command contains `telescope:prune --hours=48` with cron expression `0 0 * * *`.

- [ ] **Step 5: Run the schedule test and verify no event is registered**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Console/TelescopeScheduleTest.php
```

Expected: failure because `routes/console.php` does not register pruning.

- [ ] **Step 6: Register daily Telescope pruning**

Add the import and schedule:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('telescope:prune --hours=48')->daily();
```

- [ ] **Step 7: Run portable query and schedule tests**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Livewire/AnimeIndexTest.php tests/Feature/Console/TelescopeScheduleTest.php
```

Expected: all tests pass on SQLite.

- [ ] **Step 8: Commit query and retention changes**

```powershell
git add -- app/Models/Builders/AnimeBuilder.php routes/console.php tests/Feature/Livewire/AnimeIndexTest.php tests/Feature/Console/TelescopeScheduleTest.php
git commit -m "perf: optimize date filtering and telescope retention"
```

### Task 6: Format and verify both database targets

**Files:**
- Modify only files changed by Pint formatting.

**Interfaces:**
- Consumes: all previous tasks.
- Produces: SQLite suite evidence, reversible migration evidence, and MySQL migration/query-plan evidence.

- [ ] **Step 1: Format changed PHP files**

Run:

```powershell
docker compose exec -T app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 2: Run the focused regression set**

Run:

```powershell
docker compose exec -T app php artisan test --compact tests/Feature/Models/ModelDeletionSemanticsTest.php tests/Feature/Database/ImportIdentityConstraintsTest.php tests/Feature/Database/QueryIndexSchemaTest.php tests/Feature/PromotionVideoProcessorTest.php tests/Feature/CharacterProcessorTest.php tests/Feature/StaffProcessorTest.php tests/Feature/CompanyProcessorTest.php tests/Feature/ImportStudiosCommandTest.php tests/Feature/Livewire/AnimeIndexTest.php tests/Feature/Console/TelescopeScheduleTest.php
```

Expected: zero failures.

- [ ] **Step 3: Verify fresh SQLite migrations and rollback**

Create a dedicated empty SQLite file inside the application container:

```powershell
docker compose exec -T app touch /tmp/uanidb-schema-verification.sqlite
```

Run a fresh migration using only that file:

```powershell
docker compose exec -T -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/uanidb-schema-verification.sqlite app php artisan migrate:fresh --no-interaction
```

Roll back exactly the three migrations added by this plan:

```powershell
docker compose exec -T -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/uanidb-schema-verification.sqlite app php artisan migrate:rollback --step=3 --no-interaction
```

Remove the exact temporary file:

```powershell
docker compose exec -T app rm -f /tmp/uanidb-schema-verification.sqlite
```

Then run the focused regression set again so the in-memory test databases rebuild from all migrations.

- [ ] **Step 4: Run the complete PHPUnit suite**

Run:

```powershell
docker compose exec -T app php artisan test --compact
```

Expected: zero failures. Report any pre-existing failure by exact test name rather than hiding it.

- [ ] **Step 5: Run MySQL migrations**

Run:

```powershell
docker compose exec -T app php artisan migrate --no-interaction
```

Expected: all new migrations apply without duplicate-key or missing-index errors.

- [ ] **Step 6: Verify MySQL query plans**

Run read-only `EXPLAIN` statements through Laravel for:

```sql
SELECT id, created_at FROM activity_log ORDER BY created_at DESC LIMIT 10
```

```sql
SELECT id, title, popularity
FROM animes
WHERE deleted_at IS NULL
ORDER BY popularity DESC
LIMIT 12
```

Record the selected keys. Because `animes` currently has only about 141 rows, MySQL may rationally retain a table scan; the required verification is that the intended indexes appear in `possible_keys` and the schema contains them, not that the optimizer is forced to use them.

- [ ] **Step 7: Verify scheduler registration**

Run:

```powershell
docker compose exec -T app php artisan schedule:list
```

Expected: one daily `telescope:prune --hours=48` entry.

- [ ] **Step 8: Run final diff and migration review**

Run each command separately:

```powershell
git diff --check
```

```powershell
git status --short
```

```powershell
git diff --stat
```

Confirm unrelated pre-existing files remain untouched and every `down()` method exactly restores the prior index definitions.

- [ ] **Step 9: Commit formatting or verification-only adjustments**

If Pint changed files after the task commits:

```powershell
git add -- app database/migrations routes tests
git commit -m "style: format database optimization changes"
```
