# UAniDB — поетапний перехід до модульного моноліту

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Мета** — захистити локальні дані під час оновлень MAL і дати Filament, Artisan та чергам спільні операції імпорту з однаковими правилами.

**Архітектура** — один застосунок і одна БД. Модулі формуються навколо сценаріїв у наявних `app/Services`. Eloquent, Jobs і Filament зберігають свої простори імен. Першим модулем стане `AnimeImport`, наступними — `Sync` і каталог.

**Стек** — PHP 8.6, Laravel 13.49, Filament 5.12, Jikan 5, MySQL 8, Redis, PHPUnit 13, Docker Compose. У задачах 13–14 заплановані Saloon 4.x і Deptrac 4.x.

**Специфікація** — [межі та правила нижче](#scope), запропоновані за результатами архітектурного обговорення UAniDB. Вихідна ревізія `10fe31b`. Суміжні вимоги описано в [правилах цілісності](../specs/2026-09-19-database-integrity-performance-design.md) і [правилах сезонів](../specs/2026-12-26-seasons-premieres-continuing-design.md). У разі розбіжностей звірити поточні тести й фактичну схему.

<a id="scope"></a>
## Межі й послідовність

**Стан реалізації у гілці `refactor/uanidb-import-safety`** — реалізовано задачі 1–16. Saloon 4.5.3 і Deptrac 4.7.3 встановлено після погодження. Для Glass Moon за замовчуванням діє клієнт `laravel`, Saloon вмикається через `UKRAINIAN_DATA_GLASSMOON_CLIENT=saloon`. Перемикачі `ANIME_IMPORT_PARALLEL_DETAILS` і `QUEUE_SPLIT_WORKERS` вимкнені за замовчуванням. 28.12.2026 на локальному середовищі запущено `queue-imports`, `queue-media`, `queue-translations` і ввімкнено `QUEUE_SPLIT_WORKERS`. Воркер `queue` лишається: він обробляє службові завдання Telescope. Перед випуском провести заміри навантаження.

**Рецензія 28.12.2026** — код задач 1–16 прочитано й порівняно з попередньою версією. Виправлено:

- **Марні повторні запити.** Коли MAL відповідав, що серій або персонажів немає, планувальник питав знову щогодини. У симуляції на робочих даних (у транзакції з відкатом) це давало до 1000 завдань на добу й не лишало місця для прострочених аніме. Тепер через `detail_retry_minutes` повторюється лише невдалий запит, а порожня відповідь чекає наступного оновлення бази.
- **Зайві повні імпорти.** Повністю заповнене аніме оновлювалося вже за 10 хвилин. Тепер діють пороги 14 днів, 6 годин і 3 дні.
- **Постер.** Якщо постер не завантажився, запис `DownloadImages` має статус `Failed`.
- **Індекс.** Додано `import_logs(mal_id, job_type)`: бронювання імпорту читало й блокувало всі записи базового імпорту.

Відновлення резервної копії перевірено на окремій БД: контрольні суми 31 таблиці збіглися.

**Перевірка одночасної постановки** — на окремих MySQL і Redis без воркерів для кожного з MAL ID 42, 43, 44 і 45 виконали по два конкурентні виклики з різними прапорцями. На кожен ID припало одне завдання і один запис `Pending`. Команда `import:reconcile-pending <log-id>` перевіряє один запис старший за годину. Опція `--close` закриває його лише за відсутності відповідного завдання у звичайній, відкладеній і зарезервованій частинах ідентифікованої черги Redis.

**Перевірка черг** — `ImportDetailsWorkflowTest` запускає Laravel Worker із підставними провайдерами. Типово черга працює в SQLite у пам’яті. Для повторення на окремому Redis задати `WORKFLOW_TEST_REDIS_HOST` з адресою тимчасового сервера. Перевірено обидва варіанти, зокрема три невдалі спроби, успіх незалежних гілок, пропуск уже поставленої гілки при повторі, обробку черги медіа під час відкату і повернення до послідовного виконання. Підтвердження роботи постійних слухачів у цільовому середовищі залишається кроком розгортання.

| Етап | Задачі | Залежність | Що можна випустити | Оцінка |
|---|---|---|---|---|
| I. Дані | 1–2 | Базова ревізія | Захист епізодів і коректний час оновлення MAL | 2–4 дні |
| II. Імпорт | 3–6 | I | Спільний запис, автономні процесори, окремі операції | 4–7 днів |
| III. Синхронізація | 7–9 | I, для спільного запуску також II | Безпечний перегляд, узгоджений відбір і захист від дублювання | 3–5 днів |
| IV. Інтерфейси | 10–14 | 10 після 9, 11 незалежно, 12 після 4, 13 після експорту Glass Moon, 14 можна почати раніше | Тонші Filament і Livewire, ізоляція Jikan, пілот Saloon і контроль меж через Deptrac | 6–10 днів |
| V. Черги | 15–16 | II–III | Незалежні гілки та окремі воркери з можливістю відкату | 3–5 днів |

Попередня оцінка для одного розробника — **від 18 до 31 робочого дня**. Переоцінити після етапу I та перед зміною воркерів. Кожна задача — окрема зміна для рев’ю. Перші дві мають самостійну цінність, решту можна відкласти без незавершеної міграції.

### Загальні обмеження

- Використовувати Laravel Collections для фільтрації, перетворення й групування даних, де це спрощує код. Зберегти типи результатів публічних методів. Для великих наборів використовувати потокову обробку або LazyCollection.
- Зберегти публічні URL, прапорці CLI, імена Job-класів у серіалізованих чергах, джерела назв, зв’язки сезонів і формат журналу. Код англійською, інтерфейс українською.
- Працювати у наявних базових каталогах. У плані передбачені дві нові прямі залежності — `saloonphp/saloon` для Glass Moon та `deptrac/deptrac` для розробки. Перед встановленням погодити зміни залежностей згідно з AGENTS.md. Перенесення моделей, масове перейменування DTO й окремий сервіс для кожного CRUD поза обсягом. Схема БД не змінюється, окрім індексу з рецензії.
- Зберегти `AnimeDataProvider`, обмеження частоти запитів Jikan, `AnimeSeasonLinker` і підтримку записів після soft delete. Зовнішні запити виконувати до транзакції. Зберегти єдину транзакцію запису повного синхронного імпорту.
- Локальні `title_uk`, `synopsis_uk`, ручні назви й дані AniDB зберігаються. Неповна відповідь не дає права видаляти локальні записи. Повний список і надалі обробляється за чинними правилами видалення застарілих епізодів.
- `last_synced_at` означає час успішного запису базових даних MAL. `failed_sync_count` рахує невдалі спроби їх отримання або запису. `ImportLog` описує одну спробу. `metadata.run_id` об’єднує весь запуск, включно з кількома аніме. Успіх окремого Job не засвідчує завершення запуску.
- Нові PHP-класи й тести створювати через Artisan за правилами AGENTS.md. Перед кодом звірити версії та відповідні API з документацією Boost або встановленим пакетом. Не запускати очищення робочої БД.

### П’ять перевірок для рев’ю

1. Після успішної першої сторінки MAL повертає порожню обіцяну наступну. Перекладені епізоди залишаються в БД, повторна спроба може отримати свіжу відповідь (1).
2. Переклад, медіа або повторне використання вже імпортованої картки не приховує невдалу синхронізацію MAL (2).
3. Оновлення одного виду компаній або списку назв не стирає інші ролі, українські назви та сезон продовження (3).
4. Filament і планувальник одночасно запускають той самий імпорт для відомої картки. Окремо перевірити два запити до появи `anime_id`. У черзі залишається один базовий запуск (9).
5. Відео недоступне після всіх спроб. Зображення і переклад виконуються за наявності їхніх власних передумов, помилка відео лишається видимою (15).

### Як перевіряти кожну задачу

Команди нижче виконувати окремо в контейнері застосунку від імені `www`. Для команд із хоста використовувати такий зразок, замінюючи лише фільтр із конкретної задачі.

```powershell
docker compose exec -T -u www -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e JIKAN_LIVE_TEST=0 app php artisan test --compact --no-interaction --filter='JikanAnimeDataProviderTest|AnimeImportTest|EpisodeProcessorTest'
```

Перед зміною зафіксувати результат відповідної групи. Для виправлення спочатку відтворити дефект новим тестом. Для чистого рефакторингу зафіксувати чинну поведінку зеленим тестом до перенесення. Після реалізації повторити групу, перевірити ненульову кількість виконаних тестів, відсутність нових пропусків і помилок. У прикладах нижче шляхи тестів відносні до `tests/Feature/`, крім явно позначених `tests/Unit/`. Фігурні дужки у шляхах позначають перелік файлів.

Після редагування Filament спочатку виконати FilaCheck і усунути залишкові порушення. Після змін PHP виконати Pint, потім повторити зачеплені тести. Перед випуском етапу перевірити Larastan та повний набір Unit і Feature з налаштуваннями ізоляції вище. Кожну зміну переглядати окремо, не включати сторонні файли.

```powershell
docker compose exec -T -u www app vendor/bin/filacheck --fix --dirty
docker compose exec -T -u www app vendor/bin/pint --dirty --format agent
docker compose exec -T -u www app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec -T -u www -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e JIKAN_LIVE_TEST=0 app php artisan test --compact --no-interaction
```

---

## I. Захист даних

### 1. Перервати імпорт при неповній пагінації

**Файли** — `app/Services/AnimeApi/JikanAnimeDataProvider.php`, `app/Contracts/Services/AnimeApi/AnimeDataProvider.php`. Тести — `tests/Unit/JikanAnimeDataProviderTest.php`, `AnimeImportTest.php`, `EpisodeProcessorTest.php`, `ImportEpisodesJobTest.php`.

**Контракт** — `getAnimeEpisodes(int $id): array` повертає завершений список або кидає `JikanAnimeApiClientException`. Порожня перша сторінка без продовження допустима. Частковий запис у першій версії не потрібний, тому новий тип результату можна не вводити.

- [x] Додати `test_empty_promised_episode_page_fails_import`. У `JikanImportTest` передати локальні HTML-відповіді в парсер Jikan. Перша сторінка містить епізод 1 і посилання на другу, наступна порожня без продовження. Перевірити виняток і повторне отримання епізоду 101. Перевірити також порожню першу сторінку з ознакою продовження.
- [x] У `test_incomplete_episode_refresh_keeps_local_data_and_rethrows` та `test_failed_detail_request_preserves_existing_anime_on_force_update` підготувати епізод 101 з `title_uk = 'Перший'`. Після помилки примусового повного імпорту перевірити `$this->assertSame('Перший', $episode->refresh()->title_uk)`, старий заголовок аніме та статус `Failed`. Окремо перевірити, що Job прокидає виняток для повторної спроби.
- [x] У провайдері перевіряти порожню обіцяну сторінку до повернення списку, скинути її кеш через наявний `JikanGateway::forget($request->getPath())` і кинути виняток. Перевірити тестом повторний запит з виправленою сторінкою. Зберегти валідну нумерацію 1, 101.
- [x] Фільтр `JikanAnimeDataProviderTest|JikanImportTest|AnimeImportTest|EpisodeProcessorTest|ImportEpisodesJobTest|FillMissingAnimeDataJobTest`. Критерій випуску — неповні дані не доходять до `forceDelete()`, повний список досі прибирає застарілий запис. Це захищає від виявленого обриву, але не виявляє мовчазно обрізану останню сторінку без ознак продовження.

### 2. Відокремити журнал від актуальності базових даних

**Файли** — `app/Jobs/Concerns/TracksImportLog.php`, `app/Jobs/{ImportAnimeJob,FillMissingAnimeDataJob}.php`, `app/Services/AnimeImport/AnimeImportService.php`. Тести — `{AnimeImport,ImportAnimeJob,TranslateAnimeJob,DownloadAnimeImagesJob,ImportAniDbTitlesJob,ImportAniDbEpisodeTitlesJob,ImportEpisodesJob}Test.php`.

**Контракт** — `runWithImportLog(?Anime $anime, Closure $callback, ?int $malId = null): void` керує виключно журналом. Наявні `Anime::markAsSynced(): void` і `Anime::markSyncFailed(): void` викликає операція імпорту у двох шляхах, базовому й повному.

- [x] Розширити `test_job_translates_anime_synopsis` та додати `test_translation_failure_preserves_mal_sync_state`. Зафіксувати дату сім днів тому та дві помилки. Після перекладу перевірити `$this->assertTrue($anime->refresh()->last_synced_at->equalTo($before))` і `$this->assertSame(2, $anime->failed_sync_count)`. Повторити для медіа, AniDB, окремих епізодів і винятку перекладача.
- [x] Перевірити обидва шляхи. Пропуск існуючого запису без force залишає дату й лічильник незмінними. Помилка отримання бази або 404 для відомого MAL ID збільшує лічильник рівно на один. Успішний запис скидає його. Для нового MAL ID без картки лишається журнал помилки.
- [x] Прибрати `trackSync` і дублювання в Job, зберегти перехід Pending → Running → Completed/Failed, `job_uuid` і обробку таймаутів. Дату оновлювати у транзакції запису бази. Збій завантаження деталей до повного запису залишає стару дату й фіксується в журналі. Збій dispatch після запису не є помилкою отримання бази.
- [x] Фільтр `AnimeImportTest|ImportAnimeJobTest|TranslateAnimeJobTest|DownloadAnimeImagesJobTest|ImportAniDb.*JobTest|ImportEpisodesJobTest|FillMissingAnimeDataJobTest|DataSyncSchedulerTest`. Перевірити, що успішний окремий Job залишає попередній збій MAL видимим у центрі якості.

## II. Декомпозиція імпорту

### 3. Передати правила заміни даних процесорам

**Файли** — `app/Services/AnimeImport/AnimeImportService.php`, `app/Services/AnimeImport/Processors/{RelationProcessor,EpisodeProcessor,SeasonProcessor,TitleProcessor,TaxonomyProcessor,CompanyProcessor,ExternalLinkProcessor,RelatedAnimeProcessor,CharacterProcessor,StaffProcessor,PromotionVideoProcessor}.php`. Тести — відповідні `*ProcessorTest.php` та `AnimeImportTest.php`.

**Контракт** — єдина публічна операція процесора `sync(Anime $anime, AnimeFullDto $dto): void`. Транзакцію відкриває викликач.

- [x] Додати `test_empty_genres_keep_previous_links`, `test_studio_refresh_preserves_missing_producer_list` і `test_repeated_payload_does_not_duplicate_relations`. Порівняти ID до й після, зокрема `$this->assertTrue($anime->producers()->get()->contains($producer))`. Перевірити збереження ручної прем’єри, назв AniDB і локальних перекладів.
- [x] Реалізувати правило порожнього списку окремо для кожної ролі компанії й колекції. Зберігати попередні дані, якщо список порожній або після фільтрації немає валідних записів. Для непорожнього списку заміняти лише відповідний набір. Назви заміняти тільки для джерела Jikan. Для епізодів і сезонів зберегти наявні правила.
- [x] Перенести очищення зв’язків озвучення, ролей, відео та посилань до відповідних процесорів. Видалити `clearProcessors()` та публічний `clear()` після заміни прямих тестів очищення перевірками результату двох послідовних `sync()`. Не втратити перевірки застарілих зв’язків.
- [x] Фільтр `ProcessorTest|AnimeImportTest|AnimeSeasonLinkerTest|ImportSeasonalCommandTest|FillMissingAnimeDataJobTest`. Повторний імпорт того самого набору залишає той самий склад зв’язків.

### 4. Єдиний запис базового і повного імпорту

**Файли** — створити в `app/Services/AnimeImport/` класи `AnimeWriter.php`, `Actions/{ImportBaseAnime,ImportAnime}.php`. Змінити `AnimeImportService.php` і `app/Providers/AnimeImportServiceProvider.php`. Тести — `AnimeImportTest.php`, `ImportAnimeJobTest.php`, `ImportSeasonalCommandTest.php`.

**Контракт** — `ImportBaseAnime::handle(int $malId, bool $forceUpdate = false): ?Anime`, `ImportAnime::handle(int $malId, bool $forceUpdate = false, ?Season $season = null): ?Anime`. Обидва використовують `AnimeWriter::save(AnimeFullDto $data, ?Anime $existing, array $processors): Anime`, де список має тип `list<RelationProcessor>`.

- [x] Зафіксувати `test_base_and_full_refresh_restore_same_anime_id` і `test_processor_error_rolls_back_base_and_relations`. Перевірити `$this->assertSame($originalId, $result->id)`, той самий склад жанрів після винятку і відсутність запитів деталей у базовому режимі.
- [x] Винести з сервісу спільну перевірку пропуску, відновлення після soft delete і запис атрибутів. Зберегти виняток для пов’язаних карток-заглушок. У провайдері формувати списки базових і додаткових процесорів один раз. Передавати в writer тільки потрібний список.
- [x] Залишити журнал повного імпорту в `ImportAnime`, журнал черги в Job. Зберегти `attachListed()` для сезонного списку навіть при пропуску вже відомої картки. Старі методи `importBaseAnimeByMalId()` та `importAnimeByMalId()` делегують виклики з незмінними аргументами.
- [x] Фільтр `AnimeImportTest|ImportAnimeJobTest|ImportCommandsTest|ImportSeasonalCommandTest|ImportFromMalActionTest|ImportIdentityConstraintsTest`. На один синхронний імпорт припадає один запис журналу.

### 5. Виділити завантаження деталей і точкове виправлення

**Файли** — створити `app/Services/AnimeImport/Actions/{ImportEpisodes,ImportCharactersAndStaff,ImportPromotionVideos,FillMissingAnimeData}.php`. Змінити `app/Services/AnimeImport/AnimeImportService.php`, `app/Providers/AnimeImportServiceProvider.php`. Тести — `{AnimeImport,ImportEpisodesJob,ImportCharactersStaffJob,ImportVideosJob,FillMissingAnimeDataJob}Test.php`.

**Контракт** — перші три класи надають `handle(Anime $anime): void`. `FillMissingAnimeData::handle(Anime $anime, CatalogIssueEnum $issue): bool` повертає true, якщо проблему усунуто або її вже немає. Чинні методи сервісу залишаються сумісними.

- [x] Зафіксувати `test_manual_synopsis_added_during_fetch_wins`. У callback провайдера записати ручний опис до повернення DTO, потім перевірити `$this->assertSame('Ручний опис', $anime->refresh()->synopsis)`. Для фільму перевірити `$provider->shouldNotReceive('getAnimeEpisodes')`.
- [x] Інжектувати конкретні процесори замість пошуку через `findProcessor()`. Для жанрів використати ту саму конфігурацію `TaxonomyProcessor`, що й для бази. Персонажів і персонал записувати в одній транзакції після обох відповідей.
- [x] У точковому виправленні зберегти повторну перевірку `withCatalogIssue()` під `lockForUpdate()` після зовнішнього запиту. Порожня відповідь для досі відсутніх даних дає false. Не запускати повний імпорт.
- [x] Фільтр `AnimeImportTest|ImportEpisodes(Job|Command)Test|ImportCharacters(StaffJob|Command)Test|ImportVideosJobTest|FillMissingAnimeDataJobTest|CatalogQualityTest`. Перевірити відсутність оновлень сторонніх полів.

### 6. Відокремити пакетні сценарії

**Файли** — створити `app/Services/AnimeImport/Actions/{ImportSeasonalAnime,ImportTopAnime,ImportAnimeBatch}.php`. Змінити `app/Services/AnimeImport/AnimeImportService.php`, `app/Providers/AnimeImportServiceProvider.php`. Тести — `{ImportSeasonalCommand,ImportTopAnimeCommand,ImportCommands,AnimeImport}Test.php`.

**Контракт** — `ImportSeasonalAnime::handle(int $year, string $season, ?int $pages = null, bool $forceUpdate = false): iterable`, `ImportTopAnime::handle(string $type = 'all', int $pages = 1, bool $forceUpdate = false): array`, `ImportAnimeBatch::handle(array $malIds, bool $forceUpdate = false): array`. Залежність — `ImportAnime` із задачі 4.

- [x] Перевірити `test_repeated_season_page_stops_without_reimport`. Для сторінок [42, 43] та [42, 43] очікувати два оброблені ID, потім контрольовану помилку. Перевірити, що збій одного ID не перериває обробку наступних.
- [x] Перенести пагінацію, дедуплікацію й затримки. Зберегти потокове `yield`, повідомлення про невдалі ID, семантику `--pages`, `--force` та поточне значення типу рейтингу в CLI. Не накопичувати цілий сезон у пам’яті.
- [x] Фільтр `ImportSeasonalCommandTest|ImportTopAnimeCommandTest|ImportCommandsTest|AnimeImportTest`. Перевірити, що в старому сервісі залишилося тільки делегування. Прибирати його окремо після міграції всіх викликачів і моків.

## III. Синхронізація

### 7. Прибрати запис у БД під час попереднього перегляду

**Файли** — `app/Console/Commands/SyncAnimeCommand.php`, `app/Services/Sync/DataSyncScheduler.php`, новий `app/Services/Sync/Actions/RecalculateSyncPriorities.php`. Тести — `Console/SyncAnimeCommandTest.php`, `Services/{DataSyncScheduler,SyncPriorityCalculator}Test.php`.

**Контракт** — `RecalculateSyncPriorities::handle(bool $persist = true): int` повертає число переглянутих карток. `anime:sync --dry-run` показує кандидатів за збереженими пріоритетами, тому склад вибірки може відрізнятися після перерахунку. Явно повідомити про це у виводі. `--dry-run --recalculate` лише рахує без запису й відправки.

- [x] Розширити `test_command_dry_run_does_not_dispatch`. Для онгоїнгу з пріоритетом 0 перевірити `$this->assertSame(0.0, $anime->refresh()->sync_priority)`, `Queue::assertNothingPushed()`, відсутність нових логів і незмінний час оновлення. Перевірити обидві комбінації прапорців.
- [x] Винести перерахунок та груповий запис з `DataSyncScheduler`. При звичайному запуску зберегти поточний порядок перерахунку й відбору. Не змінювати формулу `SyncPriorityCalculator`. У dry-run без перерахунку не виконувати сканування всього каталогу.
- [x] Фільтр `SyncAnimeCommandTest|DataSyncSchedulerTest|SyncPriorityCalculatorTest|UserAnimeListObserverTest`. Звичайний `--recalculate` як і раніше записує нові значення без постановки Job.

### 8. Спільні критерії активного імпорту та планування

**Файли** — створити `app/Services/Sync/{SyncPlanner,Queries/GetNextSyncBatch}.php`, `app/Services/AnimeImport/Queries/ActiveImports.php`. Змінити `app/Services/Sync/DataSyncScheduler.php`, `app/Filament/Pages/CatalogQuality.php`, `config/services.php`. Тести — `Services/DataSyncSchedulerTest.php`, `Filament/CatalogQualityTest.php`.

**Контракт** — `ActiveImports::query(): Builder` для ImportLog, `GetNextSyncBatch::handle(int $limit = 10): Collection` для Anime, `SyncPlanner::jobsFor(Anime $anime): array` зі списком класів Jobs. Планувальник не виконує запитів та dispatch.

- [x] Додати `test_pending_by_mal_id_excludes_candidate_without_anime_id`. Перевірити `$this->assertFalse($batch->contains($anime))` для Pending незалежно від віку та для Running віком до години включно. Старий Running, Failed і Completed не блокують. Завислий Pending потребує звірки з чергою в задачі 9. Для журналу без MAL ID використати `anime_id`.
- [x] Підключити однаковий предикат у Filament і планувальнику. Використати підзапит для перевірки існування активного імпорту. Зберегти мінімальний інтервал із конфігурації. Для однакового пріоритету додати стабільне сортування за ID.
- [x] Додати `test_empty_details_do_not_starve_next_candidate`. Дві картки з різним пріоритетом, ліміт 1. Після спроби отримати відсутні епізоди першої картки з порожньою відповіддю наступний цикл за 30 хвилин повинен вибрати другу. Для автоматичних повторів окремих деталей враховувати останню завершену спробу за аніме й типом Job в ImportLog, включно з Failed. Типове значення — 60 хвилин через `services.anime_import.sync.detail_retry_minutes` у `config/services.php`. Застосовувати відбір до обмеження розміру пакета. Коли всі потрібні деталі тимчасово виключені, не запускати запасний повний імпорт. Через 60 хвилин дозволити повтор невдалого запиту. Успішну порожню відповідь повторювати лише після наступного оновлення бази. Зберегти незалежний запуск простроченої бази й ручний повтор.
- [x] Завантажити лічильники епізодів, персонажів та ознаку наявності `main_poster` у запиті вибірки. Порівняти кількість SQL-запитів при складанні плану для 1 і 10 вже завантажених карток. Очікування — нуль додаткових запитів в обох випадках.
- [x] Фільтр `DataSyncSchedulerTest|SyncAnimeCommandTest|CatalogQualityTest`. Зберегти пороги 14 днів, 6 годин для онгоїнгу при стандартній конфігурації та 3 дні для анонсу. Перевірити movie без Job епізодів.

### 9. Координувати постановку базового імпорту

**Файли** — створити `app/Services/AnimeImport/Actions/DispatchAnimeImport.php` і `app/Services/AnimeImport/ImportRunContext.php`. Змінити `app/Jobs/Concerns/TracksImportLog.php`, `app/Services/Sync/DataSyncScheduler.php`, `app/Console/Commands/Imports/{ImportAnime,ImportAnimeBatch}.php`, `app/Filament/Actions/{ImportRun,ImportFromMalAction,BatchImportFromMalAction,ReimportAnimeAction}.php`, `app/Filament/Pages/CatalogQuality.php`. Тести — створити `DispatchAnimeImportTest.php`, змінити `{ImportCommands,ImportAnimeJob,Services/DataSyncScheduler,Filament/ImportFromMalAction,Filament/CatalogQuality}Test.php`.

**Контракт** — `DispatchAnimeImport::handle(int $malId, bool $forceUpdate = false, bool $translate = false): bool`. True означає нову постановку, false — конфлікт активного базового запуску. `ImportRunContext::within(string $runId, Closure $operation): void` зберігає джерело, команду й тип проблеми. Використовувати наявний `run_id`, генерувати один на пакет за його відсутності.

- [x] Додати `test_admin_and_scheduler_share_one_pending_base_import`. Два виклики з MAL ID 42 до першого виконання дають `$this->assertCount(1, Bus::dispatched(ImportAnimeJob::class))` і `$this->assertSame(1, ImportLog::query()->count())`. Окремо перевірити конфлікт із ще невідомим `anime_id`, збереження прапорців першого запуску та різні MAL ID.
- [x] Для базового Job позначати тип операції в metadata, бо точковий ремонт також використовує `ImportJobTypeEnum::ImportAnime`. Під коротким спільним блокуванням Redis за MAL ID повторно перевірити активний базовий запуск і створити Pending. Відправляти після виходу з критичної секції, повторно використовуючи цей запис. Помилку постановки позначати Failed. Не тримати блокування під час HTTP.
- [x] Зберегти один ідентифікатор операції через повторні спроби. Під час відкладеного повтору захищати базове виконання від паралельного запису за тим самим MAL ID. Перевірити збій dispatch, аварію воркера та повтор після остаточної помилки. Для завислого Pending передбачити звірку із чергою й адресне закриття після підтвердження відсутності завдання.
- [x] Передати всі асинхронні входи базового імпорту у спільну операцію. В UI й CLI окремо показати кількість поставлених і пропущених карток, не обіцяти виконання інших прапорців при конфлікті. Для синхронного CLI зберегти окрему атомарну операцію задачі 4.
- [x] Фільтр `DispatchAnimeImportTest|ImportCommandsTest|ImportAnimeJobTest|DataSyncSchedulerTest|ImportFromMalActionTest|CatalogQualityTest|ImportLogResourceTest`. На ізольованих MySQL і Redis одночасно запустити два процеси постановки одного ID без воркера. Перевірити один Pending і одну задачу в черзі. Фейки в одному процесі цю властивість не доводять.

## IV. Межі між бізнес-логікою та інтерфейсами

### 10. Винести правила MAL і центру якості з Filament

**Файли** — створити `app/Services/AnimeImport/MalIdParser.php`, `app/Services/CatalogQuality/{Queries/CatalogIssuesQuery,Actions/ResolveCatalogIssue}.php`. Змінити `app/Filament/Actions/{ImportFromMalAction,BatchImportFromMalAction,ImportRun}.php` і `app/Filament/Pages/CatalogQuality.php`. Тести — новий `tests/Unit/MalIdParserTest.php`, `Filament/{ImportFromMalAction,CatalogQuality,AnimeResource,ImportLogResource}Test.php`.

**Контракт** — `MalIdParser::parse(string $input): ?int` і `parseEntries(string $input): array` повертають один ID або пару `array{list<int>, list<string>}`. `CatalogIssuesQuery::forIssue(CatalogIssueEnum $issue): AnimeBuilder`, `counts(): array`. `ResolveCatalogIssue::handle(CatalogIssueEnum $issue, array $ids): int` повертає число фактично поставлених завдань.

- [x] Додати `test_mixed_mal_entries_keep_order_and_rejected_values`. Для `52991, https://myanimelist.net/anime/5114 52991 xyz` перевірити `$this->assertSame([[52991, 5114], ['xyz']], $result)`. Перевірити межі 1, 4294967295, 0 та 4294967296, адреси манґи і сторонні домени.
- [x] Перенести наявний розбір з двох Filament Actions. Зберегти екранування нерозпізнаних значень та повідомлення в UI. У центрі якості перед постановкою повторно відібрати дозволені записи й перевірити наявність AniDB ID. Використовувати запит із задачі 8 і спільний запуск із задачі 9.
- [x] Для Placeholder викликати базовий імпорт, для UkrainianTitle — AniDB, для Translation — переклад лише опису, інші підтримувані проблеми передати `FillMissingAnimeDataJob`. Для FailedSync повернути 0. Залишити авторизацію, сповіщення й посилання на журнал у Filament.
- [x] Фільтр `MalIdParserTest|ImportFromMalActionTest|CatalogQualityTest|AnimeResourceTest|ImportLogResourceTest`. Звірити одне групування за `run_id`, відсутність дубля при повторному кліку й заборону для користувача без прав.

### 11. Уніфікувати фільтри й вибірки каталогу

**Файли** — `app/Dto/AnimeFilterDto.php`, `app/Enums/AnimeSortEnum.php`, `app/Livewire/AnimeIndex.php`, `app/Services/Frontend/{AnimeService,HomeService}.php`. Створити `app/Services/Frontend/Queries/{AnimeCatalogQuery,TrendingAnimeQuery}.php`. Тести — `Controllers/{AnimeController,RankingsController,SeasonsController}Test.php`, `Livewire/AnimeIndexTest.php`, `HomeControllerTest.php`.

**Контракт** — `AnimeFilterDto::fromQueryString(array $query): self` нормалізує фільтри та сортування через `AnimeSortEnum`. `AnimeCatalogQuery::paginate(AnimeFilterDto $filters, int $perPage = 24): LengthAwarePaginator`, `TrendingAnimeQuery::get(int $limit = 12): Collection`.

- [x] Додати `test_sort_aliases_produce_the_same_catalog_order`. Порівняти ID при `sort=title-asc` і старому `sort=-title`. Для `newest` очікувати `aired_from DESC`, для невідомого значення — популярність. Перевірити зворотне перетворення URL, порожні поля року, скидання сторінки та жанри через кому.
- [x] У Livewire передавати стан до однієї фабрики DTO. Назви колонок брати лише з enum. Зберегти підтримувані старі посилання з явним зіставленням параметрів, серіалізувати канонічні значення. Не передавати довільний рядок URL в `orderBy()`.
- [x] Залишити умови вибірки в `AnimeBuilder`. Винести компонування запиту каталогу і спільну вибірку популярного аніме. Після основного ключа сортування додати ID для стабільної пагінації. Перевірити, що аніме без рангу досі йдуть останніми.
- [x] Фільтр `AnimeControllerTest|AnimeIndexTest|HomeControllerTest|RankingsControllerTest|SeasonsControllerTest`. Сторінки списку й головна зберігають ліміти, порядок і завантажені зв’язки.

### 12. Локалізувати формат Jikan

**Файли** — створити `app/Services/AnimeApi/JikanAnimeMapper.php`. Змінити `app/Services/AnimeApi/JikanAnimeDataProvider.php`, `app/Dto/AnimeDto.php`, `app/Services/AnimeImport/AnimeWriter.php`. Тести — `tests/Unit/JikanAnimeDataProviderTest.php`, `{EnumColumnTypes,TitleProcessor,SeasonProcessor,AnimeImport,JikanImport}Test.php`.

**Контракт** — `JikanAnimeMapper::map(array $payload): AnimeDto`, `AnimeWriter::attributes(AnimeDto $data): array` як внутрішній метод. Зовнішній `AnimeDataProvider` зберігає типи результатів.

- [x] Зафіксувати приклади повної та скороченої відповіді для пошуку, сезону й рейтингу. Перевірити `$this->assertSame(AnimeTypeEnum::SPECIAL, $dto->type)` для TV Special, дати, тривалість, назви, номери MAL та відсутні необов’язкові поля.
- [x] Перенести розбір масивів Jikan з `AnimeDto::fromArray()` до mapper, а `toModelAttributes()` до writer. Замінити всі виклики в застосунку й тестах. Зберегти можливість створити провайдер із підставним MalClient. Переконатися, що скорочені DTO зі списків не використовуються для перезапису повної картки.
- [x] Фільтр `JikanAnimeDataProviderTest|EnumColumnTypesTest|TitleProcessorTest|SeasonProcessorTest|AnimeImportTest|JikanImportTest`. Тест із живим MAL залишається вимкненим. Повторити пошук посилань на видалені методи по `app` і `tests`.

### 13. Пілот Saloon для Glass Moon

**Передумова** — працюють `GlassMoonProvider` та його тести з [плану експорту українських даних](2026-12-28-ukrainian-sources-export.md). Це окремий наступний етап після реалізації експорту без нових пакетів. Орієнтир — 1–2 дні.

**Файли** — створити `app/Contracts/Services/UkrainianData/GlassMoonApi.php`, у `app/Services/UkrainianData/GlassMoon/` додати `LaravelGlassMoonApi.php`, `SaloonGlassMoonApi.php`, `GlassMoonConnector.php`, `Requests/{GetCategoriesRequest,GetPageRequest,GetPagesRequest}.php`. Змінити `app/Services/UkrainianData/Providers/GlassMoonProvider.php`, `app/Providers/AppServiceProvider.php`, `config/services.php`, `.env.example`, `composer.json`, `composer.lock`. Тести — новий `UkrainianData/GlassMoonApiTest.php` і чинні `UkrainianData/{GlassMoonProvider,SourceHttpClient,UkrainianDataCommands}Test.php`.

**Контракт** — `GlassMoonApi::categories(): array` повертає відповідність slug → ID, `page(int|string $idOrSlug): ?array` повертає сторінку за числовим ID чи slug, `pages(array $categoryIds, ?string $search = null): iterable` послідовно повертає масиви сторінок. Провайдер відповідає за перевірку URL, побудову `PageRef`, HTML і `SourceRecord`. Типи відповідей HTTP-клієнтів залишаються всередині адаптерів.

- [x] Звірити еталон чинного клієнта з `GlassMoonProviderTest::test_both_categories_are_listed_once_with_their_content`. Чинні тести також охоплюють фільтрацію пошуку, ID та URL сторінки.
- [x] Додати `test_both_clients_return_the_same_pages_and_records` на спільних вигаданих відповідях WordPress. Для категорій 97 і 113 та двох сторінок результатів перевірити `$this->assertSame(3, $requestCount)` разом із запитом категорій. Завантаження вже отриманого HTML не додає запитів. Звірити порядок ID, `modified`, пошук, ID, slug, відсутню сторінку та вміст записів за фіксованого часу.
- [x] Винести чинні запити через `SourceHttpClient` у `LaravelGlassMoonApi`. Вибирати адаптер у контейнері через `services.ukrainian_data.glassmoon_client` з `UKRAINIAN_DATA_GLASSMOON_CLIENT=laravel` за замовчуванням. Підтвердити чинні тести до ввімкнення другого адаптера.
- [x] Після погодження залежності перевірити сумісність [saloonphp/saloon](https://packagist.org/packages/saloonphp/saloon) 4.x із зафіксованими версіями через `composer require "saloonphp/saloon:^4.0" --dry-run`. Підключити основний пакет у `require`. Перевірити зміни lock-файлу. Окремий Laravel-плагін та плагін пагінації для пілота не потрібні.
- [x] Реалізувати адаптер `saloon` і три GET-запити до `https://gwean-maslinka.kiev.ua/wp-json/wp/v2`. Зберегти `_fields`, `categories`, `slug`, `search`, `per_page=100`, `page` і завершення за `X-WP-TotalPages`. Не дублювати завантаження вмісту. Не змінювати парсери, Jikan, DeepL, AniDB, AniTube і Toloka.
- [x] Для обох адаптерів перевірити `test_refusal_stops_without_retry` і `test_transient_error_retries_once`. Зберегти таймаути 10 і 60 секунд, User-Agent та паузу `services.ukrainian_data.delay` між спробами. На 403/429 кидати `SourceBlockedException` одразу. Для мережевої помилки чи 5xx дозволити рівно один повтор, після повторної невдачі — `SourceRequestException`. Не перемикати клієнт автоматично при відмові джерела.
- [x] Фільтр `GlassMoonApiTest|GlassMoonProviderTest|SourceHttpClientTest|UkrainianDataCommandsTest`. Виконати однакові сценарії через `Http::fake()` для Laravel і мок-клієнт Saloon без реальної мережі. Увімкнути Saloon для Glass Moon лише за однакових записів, кількості запитів і правил повтору. Для відкату повернути `laravel`, оновити конфігурацію та перезапустити довгоживучі процеси. Подальше перенесення AniDB оцінити окремо.

### 14. Перевіряти межі модулів через Deptrac

**Передумова** — базові правила можна ввімкнути до рефакторингу. Після задачі 13 перевірити ізоляцію Saloon. Орієнтир — 1 день.

**Файли** — створити `deptrac.yaml` у корені, змінити `composer.json` та `composer.lock`. Додати сценарій Composer `check:architecture`, який виконує `deptrac analyse --config-file=deptrac.yaml`. Перевірка охоплює код `app/` і запускається окремо від PHPUnit та Larastan.

- [x] Після погодження залежності перевірити `composer require --dev "deptrac/deptrac:^4.0" --dry-run`. Додати [deptrac/deptrac](https://packagist.org/packages/deptrac/deptrac) лише в `require-dev`. Перевірити сумісність із поточними PHPStan, Larastan і Symfony.
- [x] Узгодити правило для `RecordPart::isPlausibleWith()`. DTO звертається до `UkrainianData\Support\TypeComparison`. Для цього класу виділено вузький шар `TypeComparison`, доступний DTO. Решта `Support` для DTO закрита.
- [x] Описати [шари й дозволені залежності](https://deptrac.github.io/deptrac/configuration/) за просторами імен. Виділити DTO та адаптер Glass Moon в окремі шари, виключивши їх із ширших груп. Явно включити цільові класи сторонніх бібліотек до відповідних шарів, щоб перевірка бачила прямі імпорти.

| Звідки | Що перевірити |
|---|---|
| `App\Services` і `App\Contracts` | Заборонити прямі залежності від `App\Filament`, `App\Http\Controllers`, `App\Livewire`, `App\Console\Commands`, `Filament` і `Livewire` |
| `App\Dto` і `App\Services\UkrainianData\Dto` | Дозволити DTO, доменні enum і типи дат. Заборонити залежності від моделей, Eloquent, UI й HTTP-клієнтів |
| `App\Services\AnimeImport` і `App\Services\Sync` | Дозволити контракти, моделі й процесори. Заборонити прямі залежності від SDK `Jikan`, `DeepL` та `Saloon` |
| `App\Services\UkrainianData` | Залежності від `Saloon` дозволити лише всередині `App\Services\UkrainianData\GlassMoon`. Провайдер використовує `GlassMoonApi`. Доступ `DatabaseMatcher` до Eloquent залишається дозволеним |

- [x] Перевірити, що `AnimeImportService`, `SourceRecord`, `GlassMoonProvider` та `DatabaseMatcher` належать очікуваним шарам. У тимчасовій копії ввести заборонену залежність `SourceRecord` від `App\Models\Anime` через тип параметра. Очікувати ненульовий код завершення й назви обох класів у звіті. Прибрати пробну зміну і повторити перевірку.
- [x] Запустити з хоста `docker compose exec -T app composer check:architecture`. Від імені `www` Composer не читає `auth.json` з правами 600, тому для `www` є прямий виклик `vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-cache --no-progress`. Умова приймання — нуль порушень у визначених межах, без загального ігнорування наявних залежностей. Після ввімкнення додати цю команду до перевірок кожного наступного етапу та до CI, коли він з’явиться. Фільтр `GlassMoonProviderTest|DatabaseMatcherTest|SourceRecordTest` додатково перевіряє поведінку модуля.

## V. Керована зміна черг

### 15. Розділити незалежні гілки імпорту

**Файли** — створити `app/Services/AnimeImport/Actions/DispatchImportDetails.php`. Змінити `app/Jobs/ImportAnimeJob.php`, `app/Jobs/Concerns/TracksImportLog.php`, `config/services.php`, `.env.example`. Тести — `ImportAnimeJobTest.php`, `Filament/ImportFromMalActionTest.php`, новий `ImportDetailsWorkflowTest.php`.

**Контракт** — `DispatchImportDetails::handle(Anime $anime, bool $translate): void`. Перемикач `services.anime_import.parallel_details` вимкнено за замовчуванням. Попередній послідовний режим зберегти на період переходу.

| Гілка після успішної бази | Порядок виконання | Причина |
|---|---|---|
| Епізоди й переклад | ImportEpisodesJob → TranslateAnimeJob за прапорцем | Переклад читає вже записані епізоди. Для фільму без епізодів дозволити лише переклад опису |
| Персонажі й зображення | ImportCharactersStaffJob → DownloadAnimeImagesJob | Чинний Job завантажує постер і зображення персонажів та людей |
| Відео | ImportVideosJob | Від результату не залежить жодна інша гілка |

- [x] Зафіксувати старий порядок з вимкненим перемикачем. В окремому тесті нового режиму перевірити дві незалежні послідовності та `Bus::assertDispatched(ImportVideosJob::class)`. Покрити TV із перекладом і без нього, фільм, 404 та збій базового імпорту.
- [x] Передавати `run_id` і MAL ID у всі гілки. Зберігати в metadata ідентифікатор батьківської операції та заплановані кроки. Повтор після часткової постановки має запускати лише відсутні кроки. Відрізняти повтор завдання від нового свідомого запуску.
- [x] Додати `test_video_failure_does_not_block_images_or_translation`. На ізольованому воркері з підставними провайдерами довести виконання гілок за логами однієї картки й одного запуску. Відео має статус Failed, зображення та переклад — Completed. Для помилки епізодів перевірити відсутність залежного перекладу. Самі перевірки відправки недостатні.
- [x] Фільтр `ImportDetailsWorkflowTest|ImportAnimeJobTest|ImportFromMalActionTest|ImportEpisodesJobTest|ImportCharactersStaffJobTest|ImportVideosJobTest|DownloadAnimeImagesJobTest|TranslateAnimeJobTest`. Увімкнути режим спочатку в тестовому середовищі. Залишити вимкненим, якщо повтор створює дублікати або губиться контекст.

### 16. Відокремити воркери і перевірити відкат

**Файли** — `docker-compose.yml`, `config/queue.php`, `.env.example`, `app/Jobs/{ImportAnimeJob,ImportEpisodesJob,ImportCharactersStaffJob,ImportVideosJob,ImportProfileDetailsJob,FillMissingAnimeDataJob,DownloadAnimeImagesJob,TranslateAnimeJob,ImportAniDbTitlesJob,ImportAniDbEpisodeTitlesJob}.php`. Тести — новий `QueueRoutingTest.php`, `ImportAnimeJobTest.php`, `ImportDetailsWorkflowTest.php`.

**Контракт** — `queue.split_workers` із `QUEUE_SPLIT_WORKERS=false`. У звичайному режимі зберігається поточна черга з конфігурації. У розділеному режимі імпорт і деталі йдуть в `imports`, зображення в `media`, переклади та назви AniDB в `translations`. Воркер за замовчуванням залишається активним. Команда планувальника не потребує окремої черги, поки сама не є Job.

- [x] Перевірити маршрутизацію одиночних, групових і ланцюгових Job в обох режимах, у тому числі фактичну чергу другого кроку ланцюжка. Зберегти перевірку `retry_after = 900` проти максимального таймауту 600 секунд. Не підвищувати глобальну частоту запитів до MAL зі збільшенням числа воркерів.
- [x] Додати воркери у production-профіль Compose та перевірити конфігурацію з хоста командою `docker compose --profile production config --quiet`.
- [x] Розгорнути сумісний код і слухачів усіх черг, перезапустити довгоживучі воркери, лише тоді перемикати відправників.
- [x] Фільтр `QueueRoutingTest|ImportAnimeJobTest|ImportDetailsWorkflowTest|ImportCommandsTest|TranslateAnimeJobTest`. На стенді з чергою зображень перевірити, що новий базовий імпорт починається до її спорожнення.
- [x] Перед увімкненням маршрутизації звірити, що немає черги без активного слухача.
- [x] Перевірити відкат на стенді. Вимкнути нові гілки та маршрутизацію, оновити конфігурацію і процеси відправки. Дати сумісним воркерам завершити вже поставлені, відкладені й зарезервовані завдання. Зупинити додаткові воркери лише після спорожнення черг. Не очищати Redis.

## Приймання та наступні рішення

| Що спостерігати | Умова приймання |
|---|---|
| Цілісність | У сценаріях неповної відповіді зникло 0 локальних епізодів і перекладів |
| Стан MAL | 0 змін дати або лічильника від перекладу, медіа чи AniDB |
| Повторна постановка | 1 базове завдання при двох конкурентних запитах одного MAL ID |
| Планування | 0 записів та відправок у dry-run, 0 додаткових SQL-запитів при обході готової вибірки |
| Saloon | Обидва клієнти на однакових відповідях дають однакові записи й кількість запитів. Після 403/429 немає повтору |
| Deptrac | Контрольне порушення виявлене, робочий код проходить `composer check:architecture` |
| Черги | Незалежна гілка завершується після збою відео, перехід і відкат проходять без втрачених завдань |

До і після етапів III та V порівняти на однаковій вибірці час перерахунку пріоритетів, кількість запитів до MAL, час очікування базового Job і частку помилок. Зафіксувати результати в описі відповідної зміни. При втраті даних чи дублях призупинити наступний етап. Перед випуском змін, що зачіпають видалення, перевірити відновлення резервної копії на окремій БД. Відкат коду сам по собі не відновлює видалені записи.

**Окремі наступні проєкти** — незалежні часові мітки компонентів у `anime_sync_states` і перехід до інкрементального перерахунку після замірів, Horizon після рішення щодо залежностей, фізичне перенесення в `app/Domain` і `app/Integrations` після стабілізації меж. Для модулів локалізації та спільноти застосовувати ті ж правила при появі конкретних сценаріїв. Цей план не вимагає переносити всі класи одночасно.
