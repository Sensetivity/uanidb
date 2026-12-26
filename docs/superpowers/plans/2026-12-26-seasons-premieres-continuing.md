# Сезони: прем'єри й продовження окремо — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The admin shows, per season, which anime premiered in it and which continue from earlier seasons.

**Architecture:** `anime_season.is_premiere` marks one link per anime. `AnimeSeasonLinker` owns every rule (premiere, continuing seasons, current season); the import, the command and the admin call it. Filament reads the two groups through constrained relations.

**Tech Stack:** PHP 8.6, Laravel 13, Filament 5, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-26-seasons-premieres-continuing-design.md`

## Global Constraints

- Never commit; never run `migrate:fresh`, `migrate:refresh` or `db:wipe`. Run artisan with `docker compose exec -T -u www app`.
- The full fill on the real database is run by the user, after `--dry-run`.
- `Model::query()->…`; Ukrainian UI copy, English code. Public pages are not edited.
- Continuing seasons only for `TV` and `ONA`. Tolerance before a season: 14 days inclusive.

## Review Focus

- A season soft-deleted by an admin: linking must not crash on the unique `(year, season_of_year)` index or bring it back (Task 1).
- An anime without `aired_from`: no premiere, no links, no error (Task 1).
- `AIRING` with a premiere in a future season: no continuing links (Task 1).
- An import whose anime had already aired must not undo a manual premiere, even when the status changes in the same import (Task 2).
- Attaching an anime from the premieres tab must not leave two premieres (Task 4).

---

### Task 1: Premiere flag and linking rules

**Files:** Create migration `add_is_premiere_to_anime_season_table`, `app/Services/Seasons/SeasonPeriod.php`, `app/Services/Seasons/AnimeSeasonLinker.php`; modify `app/Models/{Season,Anime}.php`; test `tests/Feature/AnimeSeasonLinkerTest.php`.

**Produces:**
- `SeasonPeriod(int $year, SeasonOfYearEnum $season)`: `fromDate(CarbonInterface): self`, `fromIndex(int): self`, `fromSeason(Season): self`, `index(): int` (`year * 4 + season - 1`), `startDate(): string`, `endDate(): string`.
- `AnimeSeasonLinker`: `resolve(SeasonPeriod): Season`, `setPremiere(Anime, Season): void`, `syncPremiere(Anime, ?SeasonPeriod $malPremiere = null): void`, `attachListed(Anime, Season, bool $premiereIsNew): void`, `extendContinuing(Anime, bool $fillGaps = false): int`, `markCurrent(): Season`, `refresh(bool $all = false): array{current: string, links: int, premieres: int, seasons: int}`.
- `Season::premieres()`, `Season::continuing()`, `Anime::premiereSeasons()`.

- [ ] Failing tests: MAL premiere wins over the date; date fallback; 14 days before the next linked season shifts, 15 does not; continuing from premiere to `aired_to` / current season for TV and ONA; none for OVA, movie, not yet aired; `fillGaps` fills holes, default adds only after the last link; `setPremiere` keeps one premiere and detaches the old one only when it is earlier; trashed season; no start date; `markCurrent` leaves exactly one.
- [ ] Implement; run `php artisan test --compact --filter=AnimeSeasonLinkerTest` → PASS.

### Task 2: Import

**Files:** modify `SeasonProcessor.php`, `AnimeImportService.php`; tests `SeasonProcessorTest.php`, `ImportSeasonalCommandTest.php`.

**Consumes:** Task 1. `SeasonProcessor::sync()` calls `syncPremiere()` then `extendContinuing()`; the seasonal import calls `attachListed()`.

- [ ] Failing tests: import marks the MAL premiere and continuing seasons; a postponed upcoming anime moves; an aired one keeps a manual premiere, also when it changes from upcoming with no season move by MAL; a listed season within 14 days becomes the premiere of a new ONA.
- [ ] Implement; run `--filter='SeasonProcessorTest|ImportSeasonalCommandTest'` → PASS.

### Task 3: Command and schedule

**Files:** create `app/Console/Commands/RefreshSeasonsCommand.php`; modify `routes/console.php`; test `tests/Feature/RefreshSeasonsCommandTest.php`.

**Produces:** `seasons:refresh {--all} {--dry-run}`. Dry run executes in a transaction and rolls it back. Scheduled daily.

- [ ] Failing tests: default touches only airing anime; `--all` fills finished ones; `--dry-run` reports the same numbers and changes nothing; the schedule contains it.
- [ ] Implement; run `--filter=RefreshSeasonsCommandTest` → PASS.

### Task 4: Admin

**Files:** modify everything under `app/Filament/Resources/Seasons/` except pages Create/Edit/View, and `AnimesTable.php`; tests `SeasonResourceTest.php`, `AnimeResourceTest.php`.

- List: `name` column with «поточний» badge text, «Прем'єри», «Продовжують»; newest first; header action `refreshSeasons` «Оновити сезони».
- Season: tabs `premieres` / `continuing` / `all` with counts; «Прем'єра» column; title links to the anime; action `makePremiere` «Зробити прем'єрою» with confirmation; attach form has a «Прем'єра» toggle, on by default in the first tab.
- Form: Ukrainian labels, no `is_current`, duplicate year + season is a validation error (seasons are now created automatically, so this collision becomes common).
- Anime list: «Сезон» shows only the premiere.

- [ ] Failing tests for each line above; implement; run `--filter='SeasonResourceTest|AnimeResourceTest|SoftDeleteUxTest'` → PASS.

### Task 5: Verify

- [ ] `vendor/bin/pint --dirty --format agent`, `vendor/bin/filacheck --fix --dirty`, PHPStan on changed files.
- [ ] `php artisan migrate` on the real database, `seasons:refresh --all --dry-run`, look at both pages in a browser.
