# Database Integrity and Performance Design

**Date:** 2026-09-19  
**Status:** Approved for implementation planning

## Goal

Make deletion behavior explicit per model, prevent import-time duplication, reduce avoidable database growth, and add only the indexes supported by current application queries. Production runs on MySQL 8.0, while the automated test suite must continue to run on SQLite.

## Scope

This change covers:

- explicit soft-delete semantics for every model currently extending `BaseModel`;
- correction of `comments`, `reviews`, `user_anime_lists`, and `promotion_videos` deletion behavior;
- database constraints that protect stable import identities;
- removal of structurally redundant or ineffective indexes;
- indexes for current catalog, activity-log, import-log, media, and watchlist queries;
- scheduled Telescope pruning;
- a database-portable date-range filter for anime air dates.

It does not add database-specific dashboard aggregation SQL, introduce a search service, alter public UI behavior, change numeric column types, or delete existing production data as part of a migration.

## Deletion Semantics

`BaseModel` will no longer apply `SoftDeletes`. Models opt into soft deletion individually.

| Model | Deletion behavior | Reason |
|---|---|---|
| `Anime` | Soft delete | A catalog record may need restoration without rebuilding its relationships. |
| `Character` | Soft delete | Imported catalog identity and manual edits should remain recoverable. |
| `Person` | Soft delete | Imported catalog identity and manual edits should remain recoverable. |
| `Studio` | Soft delete | Imported catalog identity and manual edits should remain recoverable. |
| `Episode` | Soft delete | Manual removal should be recoverable; the import processor may still explicitly force-delete a replaceable episode set. |
| `Season` | Soft delete | Administrative deletion should be reversible. |
| `Comment` | Soft delete | Moderation needs a recoverable record. The table receives `deleted_at`. |
| `Review` | Soft delete | Moderation needs a recoverable record. The table receives `deleted_at`. |
| `UserAnimeList` | Hard delete | A watchlist row represents current user state and must be freely removable and re-creatable under its unique `(user_id, anime_id)` key. |
| `PromotionVideo` | Hard delete | Promotion videos are replaceable imported projections, not independent user-authored records. |

`AnimeExternalLink`, pivot records, import logs, settings, and other models that do not currently extend `BaseModel` retain their existing hard-delete behavior.

## Import Identity and Replacement

Stable upstream identifiers must be enforced by the database, not only by `updateOrCreate()`:

- unique nullable `mal_id` on `characters`, `people`, and `studios`;
- unique `mal_title` on `genres` and `themes`;
- unique `(anime_id, url)` on `anime_external_links`;
- unique `(anime_id, video_url)` on `promotion_videos`.

Where a new unique index has the same leading columns as an existing non-unique index, the non-unique index is removed in the same migration. This applies to the existing `mal_id` indexes and the standalone `anime_id` indexes on external links and promotion videos.

Current production data was checked and contains no duplicates for these keys. Nullable unique columns remain compatible with multiple `NULL` values in both MySQL and SQLite.

`PromotionVideoProcessor` continues to replace the complete imported collection. Because `PromotionVideo` becomes hard-deleting, clearing the relationship removes previous rows and repeated syncs cannot accumulate hidden soft-deleted copies. The unique key protects concurrent or duplicated input.

Import paths for the soft-deletable identity models query with trashed records included. When the same upstream `mal_id` reappears, the existing character, person, or studio is updated and restored instead of inserting a competing identity. This behavior is required before the unique indexes are added.

## Index Changes

### Remove structurally redundant indexes

The following indexes are covered by another index with the same leading column:

- `anime_licensor_anime_id_index`;
- `anime_person_anime_id_index`;
- `anime_producer_anime_id_index`;
- `anime_studio_anime_id_index`;
- `episodes_anime_id_index`.

Their covering composite indexes continue to support foreign-key checks and `anime_id` lookups.

### Remove ineffective boolean indexes

- remove `seasons_is_current_index` because the table is bounded and currently has one distinct value;
- remove `anime_producer_is_main_index` because current data has one distinct value;
- replace the standalone `anime_studio_studio_id_index` and `anime_studio_is_main_index` with `(studio_id, is_main)`, which supports both studio lookup and the actual main-studio predicate.

### Add query-driven indexes

- `activity_log(created_at)` for default descending activity views;
- `animes(deleted_at, popularity)` for public popularity ordering;
- `animes(deleted_at, created_at)` for recent-import ordering;
- `import_logs(status, started_at, anime_id)` for running-import exclusion;
- `import_logs(created_at)` for default admin ordering;
- `user_anime_lists(status, anime_id)` for watchlist priority aggregation;
- `media(model_type, collection_name, model_id)` for media-presence lookup.

The existing standalone `import_logs.status` index is removed because the new composite index preserves `status` as its leading column. Other low-cardinality enum indexes remain until production-scale query measurements justify replacement; filters still use them and the current tables are small.

## Query Portability

`AnimeBuilder::byYearRange()` will compare `aired_from` against literal date boundaries instead of applying `YEAR(aired_from)`. This keeps the predicate sargable and uses APIs that compile consistently for MySQL and SQLite.

No raw date-formatting, interval arithmetic, conditional aggregate, or database-specific dashboard SQL is added. Future dashboard aggregation work must include SQLite feature tests and a MySQL plan check before adoption.

## Telescope Retention

The scheduler registers `telescope:prune --hours=48` daily. This controls future growth but does not delete data during deployment. Existing old Telescope rows are removed only when the scheduled command runs or an operator invokes it explicitly.

## Migration Strategy

Changes are introduced through new forward-only migrations; deployed historical migrations remain unchanged.

Migrations use Laravel Schema Builder operations supported by both MySQL and SQLite. They do not contain engine-specific raw SQL. Rollbacks restore dropped indexes and remove newly added columns, constraints, and indexes. Existing data is not backfilled except for the nullable `deleted_at` columns, which naturally default to `NULL`.

## Test Strategy

The PHPUnit suite continues to use SQLite. Tests cover observable project behavior:

- deleting a comment or review hides it while preserving it in `withTrashed()`;
- deleting a watchlist entry physically removes it and permits the same user/anime pair to be created again;
- repeated promotion-video synchronization leaves one active row per anime and URL;
- duplicate stable import identifiers are rejected by the database;
- re-importing a soft-deleted character, person, or studio restores the existing identity;
- year filtering includes the exact first and last day of the requested range;
- schema migrations complete on SQLite and expose the intended project indexes.

The narrow tests run first through Docker, followed by the complete PHPUnit suite. MySQL verification runs the migrations in the application container and checks the important query plans. No test relies on MySQL-only syntax.

## Failure and Rollback Considerations

- A unique-index migration fails rather than silently deleting data if new duplicates appear between analysis and deployment.
- Index removal is reversible because every removed name and definition is recorded in the down migration.
- Removing `SoftDeletes` from `BaseModel` is safe only after each intended soft-deleting model explicitly imports and uses the trait; tests cover the divergent hard- and soft-delete cases.
- Telescope pruning is operationally destructive by design, but retention is explicit at 48 hours and no pruning occurs inside a schema migration.
