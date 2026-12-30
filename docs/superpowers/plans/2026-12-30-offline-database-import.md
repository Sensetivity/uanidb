# Каталог з offline-database і впорядковані посилання: план реалізації

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Додати до каталогу близько 25 500 аніме з offline-database, зберігати ID інших сайтів окремо від посилань і поступово дозаповнити нові аніме з MAL.

**Architecture:** ID сайтів переходять у таблицю `anime_external_ids` з джерелом (вручну, MAL, файл), і лише після цього зникає колонка `animes.anidb_id`. Ознакою «MAL ще не заповнив» стає порожнє `last_synced_at`. Файл читає генератор по рядку, кожен запис зберігає окрема дія у своїй транзакції. Дані з MAL дотягує окрема команда, яку можна зупинити й запустити знову.

**Tech Stack:** PHP 8.6, Laravel 13, MySQL 8 (тести на SQLite), Filament v5, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-30-offline-database-import-design.md`

## Global Constraints

- Лише `migrate`. Ніколи `migrate:fresh`, `migrate:refresh`, `db:wipe`.
- Не комітити: коміт лише на прохання користувача.
- Команди, що змінюють справжню базу (задача 8), запускати лише за згодою користувача.
- Нових залежностей не додавати.
- `Model::query()->…`; enum замість рядків; тексти для користувача українською, код і вивід команд англійською.
- З файлу не беремо теги, оцінки й студії. Записи без MAL ID і нові аніме з тегом `hentai` не додаємо.
- Довгі команди використовують `DisablesMemoryHogs`.
- Тести: `docker compose exec -T -u www app php artisan test --compact --filter=…`, лише для змінених файлів.
- Після змін PHP: `vendor/bin/pint --dirty --format agent`, `vendor/bin/phpstan analyse`; після змін у `app/Filament` ще `vendor/bin/filacheck --fix --dirty`. Межі модулів: `docker compose exec app composer check:architecture` (від root).

## Рішення, яких немає у специфікації

1. **Джерела описів.** Після імпорту `CollectSourcesJob` шукає аніме на Вікіпедії та ANN порціями по 40 і сам себе продовжує. Для всіх нових аніме це понад 600 запусків поспіль. Тому аніме, заповнені командою із задачі 7, отримують позначку `sources_deferred`, і автоматичний збір їх пропускає. Коли й для яких аніме її знімати, вирішує користувач; це поза планом.
2. **«Центр якості».** До пункту «Заготовки» потраплятимуть усі аніме, яких MAL ще не заповнив. Інакше решта лічильників зросла б приблизно на 25 тисяч.
3. **Ручні ID.** Щоб джерело «вручну» мало сенс, у картці аніме з'являється вкладка «ID на сайтах».

## Review Focus

- MAL дає той самий ID, що вже є з файлу: рядок один, джерело стає `Mal` (задача 1).
- AniDB ID спільний для двох аніме, але одне з них видалене: ID вважаємо не спільним (задача 1).
- Один рядок файлу пошкоджений: команда називає його номер і продовжує (задача 5).
- Адреса постера веде на заглушку `no_pic` з `raw.githubusercontent.com` (251 запис): поле лишається порожнім (задача 5).
- MAL перестав відповідати посеред черги: команда зупиняється після п'яти помилок поспіль, а не позначає помилкою всю чергу (задача 7).

## Структура файлів

```
app/Domain/Catalog/Enums/          AnimeExternalSiteEnum, ExternalIdSourceEnum
app/Domain/Catalog/ExternalIds/    ExternalIdWriter
app/Models/                        AnimeExternalId
app/Domain/AnimeImport/Dto/        CatalogEntryDto
app/Domain/AnimeImport/Enums/      CatalogEntryResultEnum, CompletionResultEnum
app/Domain/AnimeImport/OfflineCatalog/   OfflineCatalogReader
app/Domain/AnimeImport/Actions/    ImportCatalogEntryAction, ImportCatalogUkrainianTitlesAction, CompleteAnimeFromMalAction
app/Domain/AnimeImport/Queries/    CompletionQueue
app/Domain/AnimeImport/Exceptions/ AdultAnimeException
app/Console/Commands/Imports/      ImportCatalogCommand, CompleteCatalogCommand
app/Filament/Resources/Animes/RelationManagers/  ExternalIdsRelationManager
database/migrations/               створення таблиці, перенесення, sources_deferred, видалення колонки
```

## Перед початком

- [ ] Користувач комітить або відкладає нинішні зміни у робочій теці: план теж змінює `AnimeResource.php` і повторює підхід `TitlesRelationManager`.
- [ ] Створити гілку `feature/offline-database-import`. Окремий worktree потребував би власного налаштування Docker, тому працюємо в основній теці, коли інші сесії її не змінюють.

---

### Task 1: Зовнішні ID

**Files:** Create обидва enum, `AnimeExternalId.php`, `ExternalIdWriter.php`, міграцію `create_anime_external_ids_table`; Modify `app/Models/Anime.php`, `database/factories/AnimeFactory.php`; Test `tests/Unit/AnimeExternalSiteEnumTest.php`, `tests/Feature/ExternalIdWriterTest.php`

**Produces:**
- `enum AnimeExternalSiteEnum: int implements HasLabel`: `AniDb = 1`, `AniList = 2`, `Ann = 3`, `Kitsu = 4`, `AniSearch = 5`, `LiveChart = 6`, `Simkl = 7`, `AnimePlanet = 8`; `url(string $externalId): string`; `static match(string $url): ?array{site: self, id: string}`
- `enum ExternalIdSourceEnum: int implements HasLabel, HasColor`: `Manual = 1`, `Mal = 2`, `File = 3`. Менше число має перевагу.
- `ExternalIdWriter::add(Anime $anime, AnimeExternalSiteEnum $site, string $id, ExternalIdSourceEnum $source): bool`
- `ExternalIdWriter::replaceFromMal(Anime $anime, list<array{site: AnimeExternalSiteEnum, id: string}> $ids): void`
- `Anime::externalIds(): HasMany`; `Anime::mainExternalId(AnimeExternalSiteEnum $site): ?AnimeExternalId`; `Anime::importableAniDbId(): ?int`
- стан фабрики `withExternalId(AnimeExternalSiteEnum $site, string $id, ExternalIdSourceEnum $source = ExternalIdSourceEnum::Mal)`

Таблиця: `anime_id` (foreign, cascade), `site` і `source` `unsignedTinyInteger`, `external_id` `string(255)`, timestamps; unique `anime_id, site, external_id`; index `site, external_id`.

- [ ] **Step 1: Тести enum.** `match` розпізнає:

| Адреса | Результат |
|---|---|
| `https://anidb.net/anime/10143`, `https://anidb.net/perl-bin/animedb.pl?show=anime&aid=10143` | AniDb, `10143` |
| `https://anilist.co/anime/142051` | AniList, `142051` |
| `https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592` | Ann, `6592` |
| `https://kitsu.app/anime/47450`, `https://kitsu.io/anime/47450` | Kitsu, `47450` |
| `https://anisearch.com/anime/9010`, `https://livechart.me/anime/11017`, `https://simkl.com/anime/48858` | відповідний сайт |
| `https://anime-planet.com/anime/raise-a-suilen-nvade-show` | AnimePlanet, slug |
| `https://animecountdown.com/48858`, `https://en.wikipedia.org/wiki/Death_Note`, `https://www.animenewsnetwork.com/encyclopedia/people.php?id=1`, `javascript:alert(1)` | `null` |

  Для кожного сайту `match($site->url($id))` повертає той самий сайт і ID. `Ann->url('6592')` дає адресу з `www.`, як вище.

- [ ] **Step 2: Тести запису й читання:**
  - `add` удруге з тим самим ID повертає `false` і не створює рядка;
  - `add` з джерелом `Mal` для наявного `File` піднімає джерело до `Mal`; `File` не знижує `Manual`;
  - `replaceFromMal` прибирає старі ID з джерелом `Mal` лише тих сайтів, які є в новому списку, і не чіпає `Manual` та `File`;
  - `mainExternalId` обирає `Manual`, потім `Mal`, потім `File`, за рівності найменший `id`;
  - `importableAniDbId` повертає `null`, якщо той самий ID має інше невидалене аніме, і число, якщо інше аніме видалене.
- [ ] **Step 3:** Запустити `--filter='AnimeExternalSiteEnumTest|ExternalIdWriterTest'`. Очікувано: FAIL, класів немає.
- [ ] **Step 4:** Реалізувати. `mainExternalId` працює із завантаженим зв'язком `externalIds`, без окремого запиту.
- [ ] **Step 5:** Ті самі тести. Очікувано: PASS.

### Task 2: Перенесення даних і імпорт з MAL

**Files:** Create міграцію `move_known_sites_to_anime_external_ids`; Modify `app/Domain/AnimeImport/Processors/ExternalLinkProcessor.php`; Test `tests/Feature/ExternalLinkProcessorTest.php`, `tests/Feature/Database/MoveExternalIdsMigrationTest.php`

**Consumes:** `AnimeExternalSiteEnum::match`, `ExternalIdWriter::replaceFromMal`

- [ ] **Step 1: Тести процесора.** Замінити перевірки `anidb_id` на `externalIds`:
  - AniDB й ANN з відповіді MAL потрапляють в `externalIds` з джерелом `Mal`, а Вікіпедія лишається в `externalLinks`;
  - ID з файлу та ручні ID переживають імпорт;
  - порожній список посилань нічого не змінює;
  - два аніме можуть отримати той самий AniDB ID;
  - повторний імпорт тієї самої відповіді не створює дублів.
- [ ] **Step 2: Тест міграції.** Створити аніме з `anidb_id` і посиланнями AniDB, ANN та Вікіпедії, викликати `up()`. Очікувано: два ID з джерелом `Mal`, у посиланнях лишилася Вікіпедія, `anidb_id` без змін. Аніме з `anidb_id` без посилання теж отримує ID. Посилання ANN на людину (`people.php`) лишається посиланням.
- [ ] **Step 3:** Запустити `--filter='ExternalLinkProcessorTest|MoveExternalIdsMigrationTest'`. Очікувано: FAIL.
- [ ] **Step 4:** Реалізувати. Міграція працює через `DB::table` і власні регулярні вирази, без моделей та enum. Спершу переносить `anidb_id`, потім посилання порціями. Видаляє лише ті посилання, для яких рядок у новій таблиці вже є. Якщо якесь аніме з `anidb_id` не має рядка AniDB, кидає `RuntimeException` до видалення посилань. `down()` повертає адреси в `anime_external_links`.
- [ ] **Step 5:** Ті самі тести. Очікувано: PASS.

### Task 3: Перевести код з `anidb_id`

**Files:** Modify `ImportAniDbTitlesCommand`, `ImportAniDbEpisodesCommand`, `ImportAniDbTitlesJob`, `ImportAniDbEpisodeTitlesJob`, `AniDbTitleImportProvider`, `CatalogIssuesQuery`, `AnimeBuilder`, `AnimeForm`, `AnimeInfolist`, `EpisodesTable`, `AnimeResource`; Create `ExternalIdsRelationManager.php`; Test наявні тести цих класів і `tests/Feature/Filament/ExternalIdsRelationManagerTest.php`

**Consumes:** `importableAniDbId()`, `mainExternalId()`, стан фабрики `withExternalId`

**Produces:** `AnimeBuilder::withAniDbId(): self` (є хоча б один AniDB ID)

- [ ] **Step 1: Оновити тести.** Усюди `create(['anidb_id' => N])` стає `withExternalId(AnimeExternalSiteEnum::AniDb, 'N')->create()`. Додати:
  - спільний AniDB ID: обидва завдання не викликають провайдера, а завдання назв закриває журнал помилкою «AniDB ID спільний для кількох аніме.»; команда для одного аніме повертає `FAILURE`;
  - `CatalogIssuesQuery::blockedReason` дає «Немає AniDB ID» або «AniDB ID спільний для кількох аніме»;
  - сторінка перегляду показує всі ID та посилання одним списком: «Офіційний сайт», Вікіпедія, ANN, AniDB, далі решта; `javascript:` не показано; окремого поля AniDB немає.
- [ ] **Step 2: Тести вкладки «ID на сайтах»:** список з назвою сайту, ID-посиланням і джерелом; доданий або змінений запис отримує `Manual`; повтор пари сайт + ID для того самого аніме дає помилку; на сторінці перегляду й для видаленого аніме змінювати не можна.
- [ ] **Step 3:** Запустити `--filter='AniDb|CatalogQuality|AnimeResource|EpisodeResource|ExternalIdsRelationManager|ImportAnimeTitlesAction|ImportEpisodeTitleAction'`. Очікувано: FAIL.
- [ ] **Step 4:** Реалізувати. Поле `anidb_id` прибрати з форми. Вкладку зробити за зразком `TitlesRelationManager`; опис: «Імпорт з MAL оновлює лише ID з джерелом «MAL»: видалені з'являться знову. Додані та змінені вами залишаться.» `forIssue()` завантажує `externalIds` наперед.
- [ ] **Step 5:** Ті самі тести. Очікувано: PASS.
- [ ] **Step 6:** `grep -rn "anidb_id" app` показує лише `app/Domain/UkrainianData` і PHPDoc моделі `Anime`.

Колонку `anidb_id` тут не видаляємо: це задача 9.

### Task 4: Ознака «MAL ще не заповнив»

**Files:** Modify `ImportBaseAnimeAction.php`, `AnimeBuilder.php`; Test `tests/Feature/AnimeImportTest.php`, `tests/Feature/Filament/CatalogQualityTest.php`, `tests/Feature/FillMissingAnimeDataJobTest.php`

**Produces:** `AnimeBuilder::awaitingMal(): self` (`mal_id > 0` і `last_synced_at` порожнє)

- [ ] **Step 1: Тести:**
  - аніме з типом TV, постером, кількістю серій і порожнім `last_synced_at` без `--force` заповнюється з MAL;
  - аніме із заповненим `last_synced_at` без `--force` пропускається (наявний тест отримує стан `recentlySynced()`);
  - «Центр якості»: таке незаповнене аніме є в «Заготовках» і відсутнє в «Описах», «Жанрах», «Персонажах» та інших пунктах; «Помилки синхронізації» працюють як раніше.
- [ ] **Step 2:** Запустити `--filter='AnimeImportTest|CatalogQualityTest|FillMissingAnimeDataJobTest'`. Очікувано: нові тести FAIL.
- [ ] **Step 3:** Реалізувати. `isRelatedPlaceholder` в `ImportBaseAnimeAction` замінити перевіркою `last_synced_at === null`. У `withCatalogIssue` пункт `Placeholder` повертає `awaitingMal()`, а решта, крім `FailedSync`, виключає `awaitingMal()`. `relatedPlaceholders()` і `withoutPlaceholders()` лишаються для віджетів: нові аніме мають рахуватися в каталозі.
- [ ] **Step 4:** Ті самі тести разом з `ImportAnimeJobTest`. Очікувано: PASS. Де тест перевіряє повний запис, додати `recentlySynced()`, а не послаблювати перевірку.

### Task 5: Читання файлу і запис одного аніме

**Files:** Create `CatalogEntryDto`, `OfflineCatalogReader`, `CatalogEntryResultEnum`, `ImportCatalogEntryAction`; Test `tests/Unit/OfflineCatalogReaderTest.php`, `tests/Feature/ImportCatalogEntryActionTest.php`

**Consumes:** `ExternalIdWriter::add`, `AnimeExternalSiteEnum::match`, `AnimeSeasonLinker::syncPremiere(Anime, ?SeasonPeriod)`

**Produces:**
- `CatalogEntryDto` (readonly): `list<int> $malIds`, `string $title`, `AnimeTypeEnum $type`, `?AnimeStatusEnum $status`, `?int $episodeCount`, `?int $duration`, `?string $imageUrl`, `?SeasonOfYearEnum $season`, `?int $year`, `list<array{site: AnimeExternalSiteEnum, id: string}> $externalIds`, `list<string> $synonyms`, `?float $score`, `bool $isHentai`
- `OfflineCatalogReader::read(string $path): Generator<int, CatalogEntryDto|string>`: ключ є номером рядка, рядок замість DTO є описом помилки розбору
- `ImportCatalogEntryAction::handle(CatalogEntryDto $entry, bool $dryRun = false): CatalogEntryResultEnum`
- `CatalogEntryResultEnum`: `Created`, `Updated`, `Unchanged`, `NoMalId`, `SeveralMalIds`, `Hentai`, `HentaiInCatalog`, `Deleted`, `UnknownStatus`

Відповідність значень файлу:

| Поле файлу | Значення |
|---|---|
| `type` | `TV`, `MOVIE`, `OVA`, `ONA`, `SPECIAL`; `UNKNOWN` дає `AnimeTypeEnum::UNKNOWN` |
| `status` | `FINISHED`, `ONGOING` → `AIRING`, `UPCOMING` → `NOT_YET_AIRED`, `UNKNOWN` → `null` |
| `episodes` | `0` → `null` |
| `duration` | секунди в цілі хвилини з округленням униз; менше 60 с → `null` |
| `picture` | лише адреси `cdn.myanimelist.net`, решта → `null` |
| `animeSeason` | сезон і рік разом; `UNDEFINED` або без року → обидва `null` |
| `score` | `score.median` |
| `tags` | лише ознака `hentai` |

- [ ] **Step 1: Тести читання** на невеликому JSONL у тесті: перший рядок із метаданими пропущено; кожен рядок таблиці вище; AnimeCountdown і MAL не потрапляють в `externalIds`; два MAL ID дають два елементи; пошкоджений рядок дає текст помилки, а наступний читається.
- [ ] **Step 2: Тести запису:**
  - нове аніме має назву, тип, статус, серії, тривалість, постер, прем'єрний сезон, ID з джерелом `File`; `last_synced_at`, `aired_from`, `score` порожні;
  - другий запуск дає `Unchanged`, а кількість аніме, ID та сезонів не змінюється;
  - у наявному аніме заповнено лише порожні поля; наявний прем'єрний сезон не змінено, навіть якщо статус `NOT_YET_AIRED`;
  - заготовка (`UNKNOWN`, `NOT_YET_AIRED`, `last_synced_at` порожнє) отримує тип і статус `FINISHED`; аніме з MAL зі статусом `NOT_YET_AIRED` статус зберігає;
  - `Hentai` не створює аніме; `HentaiInCatalog` нічого не змінює; `Deleted` не відновлює; `SeveralMalIds`, `NoMalId` і нове аніме без статусу (`UnknownStatus`) нічого не пишуть;
  - `dryRun` повертає `Created` або `Updated` і нічого не пише.
- [ ] **Step 3:** Запустити `--filter='OfflineCatalogReaderTest|ImportCatalogEntryActionTest'`. Очікувано: FAIL.
- [ ] **Step 4:** Реалізувати. Один запис - одна транзакція. Сезон записувати через `syncPremiere` лише тоді, коли `premiereSeasons()` порожній.
- [ ] **Step 5:** Ті самі тести. Очікувано: PASS.

### Task 6: Команда `import:catalog`

**Files:** Create `ImportCatalogUkrainianTitlesAction.php`, `ImportCatalogCommand.php`; Test `tests/Feature/ImportCatalogCommandTest.php`

**Consumes:** усе з `Produces` задачі 5

**Produces:**
- `import:catalog {--dry-run} {--limit= : Stop after this many new anime} {--path=offline-database/anime-offline-database.jsonl}`
- `ImportCatalogUkrainianTitlesAction::handle(string $path, bool $dryRun = false): int`: додає назви з `anidb/titles-uk.json` мовою `uk` з типом `Syn` і AniDB ID з джерелом `File`; повертає кількість нових назв

- [ ] **Step 1: Тести:**
  - підсумок показує кількість для кожного `CatalogEntryResultEnum`;
  - `--limit=1` зупиняється після одного нового аніме; `--limit=0` дає `INVALID`; відсутній файл дає `FAILURE` з його назвою;
  - `--dry-run` не змінює `animes`, `anime_external_ids`, `anime_titles`, `anime_season`;
  - пошкоджений рядок і помилка запису одного аніме потрапляють у звіт, решта імпортується, код завершення `FAILURE`;
  - українські назви додаються, повторний запуск нічого не додає, а наявна така сама назва зберігає свій тип;
  - `report.json` поруч із файлом містить списки `several_mal_ids`, `hentai_in_catalog`, `deleted`, `unknown_status`, `errors` і `ukrainian_title_candidates`.
- [ ] **Step 2:** Запустити `--filter=ImportCatalogCommandTest`. Очікувано: FAIL.
- [ ] **Step 3:** Реалізувати. Кандидат в українські назви - синонім з літерою `ґ`, `є`, `ї` або `і`, без `ў`, `ы`, `э`, `ё`, `ъ` та казахських літер, якого немає в `titles-uk.json`. Кандидатів лише записати у звіт. Перед роботою вивести `Highest anime ID before the import: N`: це число потрібне задачі 7.
- [ ] **Step 4:** Ті самі тести. Очікувано: PASS.

### Task 7: Команда `import:complete`

**Files:** Create `AdultAnimeException`, `CompletionResultEnum`, `CompleteAnimeFromMalAction`, `CompletionQueue`, `CompleteCatalogCommand`, міграцію `add_sources_deferred_to_animes_table` (`boolean`, default `false`); Modify `ImportAnimeAction.php`, `AnimeImportService.php`, `AnimeBuilder::awaitingSources()`, `EventServiceProvider.php`, `DownloadAnimeImagesJob.php`, `DownloadImagesCommand.php`; Test `tests/Feature/CompleteCatalogCommandTest.php`, `tests/Feature/ImportCommandsTest.php`, `tests/Feature/DownloadAnimeImagesJobTest.php`, `tests/Feature/AnimeDescriptions/CollectSourcesTest.php`

**Consumes:** `awaitingMal()`, `OfflineCatalogReader::read`

**Produces:**
- `ImportAnimeAction::handle(int $malId, bool $forceUpdate = false, ?Season $season = null, bool $rejectAdult = false): ?Anime` і такий самий новий параметр у `AnimeImportService::importAnimeByMalId`
- `CompleteAnimeFromMalAction::handle(Anime $anime): CompletionResultEnum` (`Completed`, `Adult`, `NotFound`, `Failed`)
- `CompletionQueue::malIds(string $catalogPath, ?int $maxId, int $limit): list<int>`
- `import:complete {--limit=500} {--max-id= : Only anime with an ID up to this one} {--dry-run}`
- `import:download-images … {--posters-only}`; `DownloadAnimeImagesJob::__construct(int $animeId, bool $posterOnly = false)`

- [ ] **Step 1: Тести черги:** спершу аніме з медіаною від 7 за спаданням оцінки, потім решта за `id`; `--max-id` обмежує вибірку; пропущено аніме з `failed_sync_count >= 3`, з рейтингом `Rx`, з тегом `hentai` у файлі та вже заповнені.
- [ ] **Step 2: Тести заповнення:**
  - звичайне аніме отримує всі дані, `last_synced_at` і `sources_deferred = true`; `CollectSourcesJob` і `DownloadAnimeImagesJob` не поставлено в чергу; ID з файлу збережено;
  - для `Rx` запити персонажів і серій не йдуть, записано лише `rating`, `last_synced_at` порожнє, результат `Adult`;
  - звичайний імпорт з адмінки `Rx` не відхиляє і `CollectSourcesJob` ставить, як раніше.
- [ ] **Step 3: Тести команди:** другий запуск продовжує з незаповнених; п'ять помилок поспіль зупиняють команду з `FAILURE`, а успіх між ними скидає лічильник; `--dry-run` показує кількість і перші 20 назв без запитів; наприкінці виведено список усіх аніме з `Rx`, середній час на аніме й залишок черги.
- [ ] **Step 4: Тест постерів:** `--posters-only` завантажує лише `main_poster`, без персонажів і людей.
- [ ] **Step 5:** Запустити `--filter='CompleteCatalogCommandTest|ImportCommandsTest|DownloadAnimeImagesJobTest|CollectSourcesTest'`. Очікувано: FAIL.
- [ ] **Step 6:** Реалізувати. `AdultAnimeException` кидати в `buildFullDto` до запитів деталей; `CompleteAnimeFromMalAction` впізнає її через `getPrevious()`. `sources_deferred` ставити до імпорту, а якщо результат не `Completed`, повертати попереднє значення: слухач `AnimeImported` спрацьовує всередині нього, і його умову теж треба доповнити. Паузу між запитами вже тримає `JikanGateway`. `SIGINT` і `SIGTERM` завершують поточне аніме й зупиняють команду.
- [ ] **Step 7:** Ті самі тести разом з `AnimeImportTest`. Очікувано: PASS.

### Task 8: Запуск на справжній базі

Кожен крок лише за згодою користувача.

- [ ] **Step 1:** Повний набір тестів, PHPStan, Pint, перевірка меж модулів. Очікувано: без помилок.
- [ ] **Step 2:** Копія бази в `storage/app/backups/before-offline-database-<дата>.sql.gz`; перевірити, що архів розпаковується і містить `animes`.
- [ ] **Step 2а:** Репетиція на окремій базі MySQL, відновленій з цієї копії: `migrate` та `import:catalog`. Досі все перевірено лише на SQLite.
- [ ] **Step 2б:** Зупинити обробники черги імпорту на час міграції й запустити їх знову після неї: обробник зі старим кодом писав би ID у старі місця.
- [ ] **Step 3:** Записати кількість `anidb_id`, посилань AniDB й ANN, виконати `php artisan migrate`, порівняти. На 2026-12-30 це 1197, 1291 і 1185. Очікувано: рядків AniDB стільки, скільки було посилань AniDB, рядків ANN стільки, скільки посилань ANN. 55 AniDB ID спільні для кількох аніме: їхні назви більше не імпортуються автоматично.
- [ ] **Step 3а:** Звіт перенесення: показати посилання з `anidb.net` та `animenewsnetwork.com`, які лишилися в `anime_external_links`, бо з них не вдалося дістати ID.
- [ ] **Step 4:** `import:catalog --dry-run`. Очікувано: близько 25 500 `Created`, 10 976 `NoMalId`, 1656 `Hentai`, 19 `HentaiInCatalog`, до 8 `SeveralMalIds`. Помітну різницю пояснити до запису.
- [ ] **Step 5:** `import:catalog --limit=100`, потім `import:complete --limit=20`. Користувач переглядає аніме на сайті та в адмінці, `report.json` і середній час на аніме.
- [ ] **Step 6:** Увесь файл: `import:catalog`. Зберегти виведене `Highest anime ID before the import` з першого запуску (крок 5): воно відокремлює заготовки.
- [ ] **Step 7:** `import:complete --max-id=<це число>` до порожньої черги, потім `import:complete` порціями. Час на решту порахувати із середнього в кроці 5.
- [ ] **Step 8:** `import:download-images --all --posters-only`, коли користувач вирішить. Без цього сайт показує постери з адреси MAL.

### Task 9: Видалити `animes.anidb_id`

Окремо, коли користувач підтвердить, що після задачі 8 усе працює.

**Files:** Create міграцію `drop_anidb_id_from_animes_table`; Modify PHPDoc моделі `Anime`; Test `tests/Feature/Database/MoveExternalIdsMigrationTest.php`

- [ ] **Step 1:** Тест: `down()` повертає колонку й заповнює її для аніме з неспільним AniDB ID. Тест міграції із задачі 2 перед перевіркою сам додає колонку, якщо її немає.
- [ ] **Step 2:** Реалізувати. Перед видаленням `up()` кидає `RuntimeException`, якщо `anidb_id` заповнені, а рядків AniDB в `anime_external_ids` немає зовсім. Порівнювати кожен рядок не можна: ID могли видалити вручну у вкладці «ID на сайтах».
- [ ] **Step 3:** Запустити `--filter='MoveExternalIds|AniDb|AnimeResource'`. Очікувано: PASS.
- [ ] **Step 4:** Свіжа копія бази, потім `php artisan migrate`, за згодою користувача.
