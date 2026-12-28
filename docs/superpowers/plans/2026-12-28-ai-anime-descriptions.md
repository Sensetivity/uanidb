# ШІ-описи аніме через агента: план реалізації

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Візард в адмінці веде користувача від вибору аніме до публікації українського опису, який за фактами з джерел пише Claude Code.

**Architecture:** Модуль `app/Domain/AnimeDescriptions` зберігає партії, стани й правила. Команди Artisan обмінюються з Claude Code файлами JSON у `storage/app/ai-descriptions/` і записують перевірений результат у базу. Сторінки Filament читають лише базу й викликають дії модуля.

**Tech Stack:** PHP 8.6, Laravel 13, Filament 5.12, Livewire 4, PHPUnit, навичка й агенти Claude Code.

**Spec:** `docs/superpowers/specs/2026-12-28-ai-anime-descriptions-design.md`

## Global Constraints

- **Не починати, доки не закомічено перенос коду в `app/Domain` та `app/Integrations`.** Після цього звірити шляхи з цим планом.
- Не комітити: коміт лише на прохання користувача. Не запускати `migrate:fresh`, `migrate:refresh`, `db:wipe`.
- Нових залежностей не додавати.
- `Model::query()`, фігурні дужки завжди, enum-и з `HasLabel`/`HasColor`/`HasIcon`, іконки з `Heroicon`. Код англійською, тексти для користувача українською.
- До 10 аніме в партії; типовий фільтр: два джерела або більше.
- Довжина тексту 200–800 знаків; збіг понад 4 слова поспіль з українським джерелом є серйозною проблемою; до 2 повторів тексту.
- `plot` статей Вікіпедії ніколи не потрапляє в завдання.
- Рядок на сайті дослівно: «Опис створено за допомогою ШІ та перевірено редактором».
- Команди запускати як `docker compose exec -T -u www app …`. Тести: `php artisan test --compact --filter=…`, незалежні набори паралельно. Після змін PHP: `vendor/bin/pint --dirty --format agent`, `vendor/bin/phpstan analyse`; після змін у `app/Filament/`: `vendor/bin/filacheck --fix --dirty`. Перевірка меж модулів: `docker compose exec -T app composer check:architecture`.

## Review Focus

- Аніме прибрали з партії, поки агент працює: `submit` відмовляє з поясненням, стан лишається «відхилено» (задача 4).
- Дві вкладки створюють партії з тим самим аніме: друга отримує відмову з назвою аніме (задача 2).
- Агент записав JSON з BOM або в огорожі ```: BOM приймається, огорожа дає відмову з назвою файлу, а не виняток PHP (задача 4).
- Різні апострофи (`'`, `’`, `ʼ`) і тире не приховують збігу фраз (задача 3).
- Аніме видалено (soft delete) після схвалення: публікація решти триває, це аніме названо в повідомленні (задача 5).

## Структура файлів

```
app/Models/            AnimeDescriptionBatch, AnimeDescription, AnimeSourceCount
app/Domain/AnimeDescriptions/
  Enums/               DescriptionStatusEnum, DescriptionStageEnum, DescriptionSourceEnum, ContinuationEnum
  Dto/                 SourceText, DescriptionProblem
  Exceptions/          DescriptionException
  Sources/             AnimeSourceReader, SourceCounter
  Franchise/           FranchiseFinder, NameGlossary
  Checks/              CopiedPhraseFinder, TextChecker
  Files/               TaskFiles
  Actions/             CreateBatchAction, StartDescriptionAction, SubmitDescriptionAction,
                       ReviewDescriptionAction, PublishDescriptionsAction
  Jobs/                RebuildSourceCountsJob
app/Console/Commands/Descriptions/   Prepare…, Start…, Stage…, Submit…, IndexDescriptionSourcesCommand
app/Filament/Resources/AnimeDescriptionBatches/   Resource, Pages/{List,Create,Process}, Tables/
resources/views/filament/pages/anime-descriptions/   steps, create, process
public/images/help/ai-descriptions.svg
.claude/skills/describe-anime/SKILL.md, .claude/agents/anime-description-{facts,writer,checker}.md
```

---

### Task 1: Джерела та їх кількість

**Files:** Create `Sources/*`, `Enums/DescriptionSourceEnum`, `Dto/SourceText`, `Jobs/RebuildSourceCountsJob`, модель і міграція `anime_source_counts`, `IndexDescriptionSourcesCommand`. Modify `RecordStore` (модуль `UkrainianData`), `deptrac.yaml`. Test `tests/Feature/AnimeDescriptions/AnimeSourceReaderTest.php`, `SourceCounterTest.php`.

**Produces:**
- `DescriptionSourceEnum: string` = `mal | ukrainian | wikipedia | ann`
- `SourceText(DescriptionSourceEnum $kind, string $language, string $label, ?string $url, string $text, ?string $relation, array $alsoUsedFor)`, `toArray()`, `fromArray()`
- `RecordStore::animeByMalId(int): ?array`, `wikiByMalId(int): ?array`, `annByMalId(int): ?array`
- `AnimeSourceReader::read(Anime $anime): list<SourceText>`; `AnimeSourceReader::count(Anime $anime): int`
- `SourceCounter::rebuild(): int` (кількість оновлених аніме)
- Таблиця `anime_source_counts`: `anime_id` унікальний з каскадним видаленням, `ukrainian`, `wikipedia`, `ann` (unsigned tiny), `counted_at`. MAL тут немає: його додає запит.
- `AnimeBuilder::withDescriptionSourceTotal()`: додає `description_sources_total` = сума трьох колонок + 1, якщо `synopsis` не порожній.

- [ ] **Step 1: Тести читання** (`Storage::fake('local')`, вигадані тексти)
  - `test_every_ukrainian_description_is_a_separate_source`: 3 `descriptions_uk` → 3 джерела `ukrainian`, `url` узято з `releases` за `record`.
  - `test_records_without_a_plot_are_not_sources`: стаття без `plot_opening` і запис ANN без `plot` → `[]`.
  - `test_wikipedia_plot_never_leaves_the_reader`: `plot` = «Розв'язка» → жоден `text` її не містить; `text` = `intro` + порожній рядок + `plot_opening`.
  - `test_wikipedia_and_ann_count_once`: статті `uk` та `en` → `read()` дає 2 тексти, `count()` дає 1.
- [ ] **Step 2: Тести підрахунку.** `test_rebuild_counts_files_and_the_query_adds_mal`: 2 українські + ANN + `synopsis` → `description_sources_total` = 4; після очищення `synopsis` без перерахунку = 3. `test_rebuild_removes_counts_of_vanished_files`. Команда `descriptions:index` друкує `{"counted":N}`.
- [ ] **Step 3: Запустити, переконатися, що падають.**
- [ ] **Step 4: Реалізувати.** `RecordStore` читає один файл через наявний `read()`. Команда використовує `DisablesMemoryHogs`. У `deptrac.yaml` шар `AnimeDescriptions` (без `Dto`, `Enums`) з правилом `[Data, DomainTypes, Persistence, UkrainianData]` і дозвіл для `Presentation`.
- [ ] **Step 5: Тести проходять**, архітектурна перевірка без порушень.

### Task 2: Партії, стани та франшиза

**Files:** Create моделі `AnimeDescriptionBatch`, `AnimeDescription` з фабриками, 3 міграції: дві таблиці та колонка `animes.synopsis_uk_description_id` (`nullOnDelete`), `DescriptionStatusEnum`, `DescriptionStageEnum`, `ContinuationEnum`, `DescriptionException`, `CreateBatchAction`, `FranchiseFinder`, `NameGlossary`. Modify `Anime`. Test `CreateBatchTest`, `DescriptionStatusTest` (unit), `FranchiseTest`.

**Consumes:** `AnimeSourceReader::read()`.

**Produces:**
- `DescriptionStatusEnum: int`: `Queued=1, InProgress=2, InReview=3, InsufficientData=4, Returned=5, Approved=6, Rejected=7, Published=8`; `canBecome(self): bool`, `isFinal(): bool`

| Зі стану | Можна в |
|---|---|
| Queued | InProgress, Rejected |
| InProgress | InProgress, InReview, InsufficientData, Queued, Rejected |
| InReview | Approved, Returned, Rejected |
| Returned | InProgress, Rejected |
| Approved | InReview, Published, Rejected |
| InsufficientData, Rejected, Published | кінцеві |

- `DescriptionStageEnum: string` = `facts | writing | checking`; `ContinuationEnum: string` = `sequel | first | unknown`
- `AnimeDescription`: поля зі специфікації; касти `sources`, `facts`, `names`, `conflicts`, `problems` → `array`; `batch()`, `anime()`, `reviewer()`; `moveTo(DescriptionStatusEnum): void` кидає `DescriptionException` за забороненого переходу
- `AnimeDescriptionBatch::descriptions()`, `isFinished(): bool`
- `Anime::synopsisDescription(): BelongsTo`; подія `saving`: порожній `synopsis_uk` очищує `synopsis_uk_description_id`
- `CreateBatchAction::handle(User $user, list<int> $animeIds): AnimeDescriptionBatch`
- `FranchiseFinder::ids(Anime): list<int>` (без самого аніме), `continuation(Anime): ContinuationEnum`, `previousTitles(Anime): list<string>`, `order(Collection<AnimeDescription>): Collection`
- `NameGlossary::for(AnimeDescription): list<array{use: string, who: string, variants: list<string>}>`

- [ ] **Step 1: Тест переходів**: data provider з таблиці вище, дозволені та всі інші.
- [ ] **Step 2: Тести партії.** Знімок `sources` не змінюється після зміни файлів; 0 або 11 аніме, аніме без джерел → `DescriptionException`; аніме з незавершеної партії → повідомлення містить його назву, нічого не створено; після `Rejected` те саме аніме можна взяти знову.
- [ ] **Step 3: Тести франшизи.** Ланцюг A–B–C через `related_anime` в обох напрямках знаходить усі три; `OTHER` і `CHARACTER_STORY` не з'єднують; цикл завершується. `continuation`: є `PREQUEL` → `sequel`; `last_synced_at` заповнено й приквела немає → `first`; порожня картка → `unknown`. `order`: за `aired_from`, без дати в кінці. Словник: імена зі схваленого опису важать більше за імена з тієї самої партії; `Rejected` не враховується.
- [ ] **Step 4: Тест позначки**: очищення `synopsis_uk` скидає `synopsis_uk_description_id`, ручна правка ні.
- [ ] **Step 5: Реалізувати.** `CreateBatchAction` у транзакції з `lockForUpdate()` на рядках `animes`. Для пошуку франшизи обхід у ширину: один запит на рівень, а не на аніме.
- [ ] **Step 6: Тести проходять.** `php artisan migrate` на локальній базі лише після `--pretend` і показу SQL користувачеві.

### Task 3: Автоматичні перевірки тексту

**Files:** Create `Checks/CopiedPhraseFinder`, `Checks/TextChecker`, `Dto/DescriptionProblem`. Test `tests/Unit/AnimeDescriptions/CopiedPhraseFinderTest.php`, `TextCheckerTest.php`.

**Produces:**
- `DescriptionProblem(string $type, bool $serious, string $quote, string $comment, string $fix, string $origin, string $textHash)`; `origin` = `agent | automatic`; `type` = `unsupported | contradicted | spoiler | copied | language | length`
- `CopiedPhraseFinder::find(string $text, list<string> $sources, list<string> $names): ?string` (найдовша спільна фраза від 5 слів)
- `TextChecker::hash(string $text): string` (sha256 тексту після `trim` і заміни CRLF на LF)
- `TextChecker::check(string $text, list<SourceText> $sources, array $names): list<DescriptionProblem>`: порівнює лише з джерелами мовою `uk`; `copied` серйозна, `length` ні

- [ ] **Step 1: Тести фраз.** 4 спільні слова → `null`; 5 → фраза; регістр, кома, `—`/`-`, `'`/`’`/`ʼ` не заважають збігу; ім'я з `names` (у тому числі у `variants` і в іншому відмінку зі спільною основою від 4 літер) розриває послідовність; англійське джерело не порівнюється.
- [ ] **Step 2: Тести довжини**: 199 і 801 знак → проблема `length`, 200 і 800 → немає (рахувати `mb_strlen`).
- [ ] **Step 3: Реалізувати.** Слова нормалізувати, послідовності по 5 слів зберегти в множині для джерела, збіг розширювати праворуч.
- [ ] **Step 4: Тести проходять.**

### Task 4: Команди обміну з Claude Code

**Files:** Create `Files/TaskFiles`, `StartDescriptionAction`, `SubmitDescriptionAction`, команди `Prepare`, `Start`, `Stage`, `Submit`. Test `tests/Feature/AnimeDescriptions/DescriptionCommandsTest.php`.

**Consumes:** усе з задач 1–3.

**Produces** (один рядок JSON у stdout; відмова: код 1 і `{"error":"…"}`):

| Команда | Відповідь |
|---|---|
| `descriptions:prepare {batch}` | `{"batch":12,"items":[{"mal_id":1,"title":"…","status":"queued","needs_facts":true}]}` |
| `descriptions:start {batch} {malId}` | `{"dir":"storage/app/ai-descriptions/12/mal-1/1","needs_facts":true}` |
| `descriptions:stage {batch} {malId} {stage} {--draft=}` | `{"stage":"checking","text_hash":"…","problems":[…]}`; хеш і автоматичні проблеми лише для `checking` |
| `descriptions:submit {batch} {malId} {--draft=} {--with-problems} {--failed=}` | `{"accepted":true,"status":"in_review","problems":[…]}` |

Файли заходу: `task.json`, `facts.json`, `draft-{n}.json`, `review-{n}.json`, `n` від 1. `task.json`: `title`, `title_original`, `titles_uk_variants`, `year`, `type`, `season` (`null`, якщо припущений), `continuation`, `previous_titles`, `sources`, `glossary`, `previous_text`, `remark`. Для повернутого аніме `start` кладе `facts.json` з бази, `needs_facts` = `false`.

`submit`:
1. `--failed` → `Queued`, причина в `failure_reason`.
2. `facts.enough === false` → `InsufficientData`, `missing` у `failure_reason`; чернетка не потрібна.
3. Перевірити формат `facts`, `draft`, `review` і те, що `review.text_hash` збігається з хешем чернетки. Помилка → відмова завжди.
4. Є серйозна проблема (агента чи автоматична) або проблема довжини й немає `--with-problems` → `{"accepted":false,"problems":[…]}`, код 0, стан не змінюється.
5. Інакше записати `facts`, `names`, `conflicts`, `text`, `generated_text`, `problems`, стан `InReview`, `stage` = `null`.

- [ ] **Step 1: Тест повного шляху**: `prepare` → `start` → файли → `stage checking` → `submit`; у базі `InReview`, текст і факти збережено.
- [ ] **Step 2: Тести відновлення**: `InProgress` знову в списку `prepare`; повторний `start` створює папку `2`, стару не чіпає; словник містить імена з щойно готового аніме тієї самої партії.
- [ ] **Step 3: Тести відмов**: чужий хеш; BOM прийнято; JSON в огорожі ``` → помилка з назвою файлу; відсутній файл → помилка з назвою; серйозна проблема без і з `--with-problems`; `--failed`; `enough: false` без чернетки; `Rejected` під час роботи → відмова, стан не змінено; аніме не з цієї партії.
- [ ] **Step 4: Реалізувати**, запис файлів через тимчасовий файл, як у `RecordStore`.
- [ ] **Step 5: Тести проходять.**

### Task 5: Перевірка користувачем і публікація

**Files:** Create `ReviewDescriptionAction`, `PublishDescriptionsAction`. Test `ReviewDescriptionTest`, `PublishDescriptionsTest`.

**Produces:**
- `ReviewDescriptionAction`: `approve(AnimeDescription, User, bool $confirmed = false)`, `undoApproval(AnimeDescription)`, `edit(AnimeDescription, string $text, array $names)`, `return(AnimeDescription, User, string $remark)`, `reject(AnimeDescription, User)`
- `AnimeDescription::blockingProblems(): list<DescriptionProblem>` (серйозні, що стосуються поточного тексту або агентські з попередньої версії)
- `PublishDescriptionsAction::handle(list<int> $descriptionIds, array<int, string> $confirmedHashes): array{published: list<int>, skipped: array<int, string>}`; `$confirmedHashes`: id опису → хеш наявного `synopsis_uk`, який бачив користувач

- [ ] **Step 1: Тести перевірки.** Схвалення із серйозною проблемою без `$confirmed` → `DescriptionException`, з ним → `Approved`; `edit` перезапускає автоматичні перевірки, агентські проблеми лишаються зі старим `textHash`, `generated_text` не змінюється; порожнє зауваження → виняток; `return` збільшує `rounds`.
- [ ] **Step 2: Тести публікації.** Порожній `synopsis_uk` → записано текст, `synopsis_uk_description_id`, `published_at`; наявний опис без хешу → у `skipped`, опис не змінено; правильний хеш → замінено, старий у `replaced_text`; опис змінився після хешу → `skipped`; видалене аніме → `skipped`, решту опубліковано; `TranslateAnimeJob` після публікації опис не чіпає.
- [ ] **Step 3: Реалізувати.** Кожне аніме в окремій транзакції з `lockForUpdate()`.
- [ ] **Step 4: Тести проходять.**

### Task 6: Візард

**Files:** Create ресурс, сторінки, таблиці та Blade зі структури вище. Test `tests/Feature/Filament/AnimeDescriptionBatchResourceTest.php`. Перед роботою: навички `filament-development`, `testing-best-practices`.

**Consumes:** дії задач 2 і 5, `withDescriptionSourceTotal()`, `RebuildSourceCountsJob`.

Меню: «Описи від ШІ», група «Контент», одразу після «Центру якості». `ListDescriptionBatches` (список), `CreateDescriptionBatch` (крок 1, `HasTable`), `ProcessDescriptionBatch` (кроки 2–5, `#[Url] public string $step` = `task | progress | review | publish`). Смуга п'яти кроків: спільний Blade-фрагмент на кнопках Filament, як у `catalog-quality.blade.php`. Макет: https://claude.ai/artifact/JJw3yBPATiGwhSXMxzqNaf

Крок за замовчуванням: є `InReview` → `review`; інакше є `Queued`/`Returned`/`InProgress` → `task`; інакше `publish`.

- [ ] **Step 1: Тести кроку 1.** Типово видно аніме з ≥2 джерелами без опису, більша кількість угорі; фільтр «Уже мають опис»; аніме з незавершеної партії не вибирається, причину показано; 11 вибраних → сповіщення, партію не створено; створення переходить на крок «Завдання»; «Перерахувати джерела» ставить завдання в чергу.
- [ ] **Step 2: Тести кроків 2–3.** Видно `/describe-anime {id}`; стани й етапи; `wire:poll.10s` лише на кроці «Виконання» незавершеної партії; `updated_at` старіший за 15 хвилин у `InProgress` → підказка запустити команду ще раз; видно `failure_reason`.
- [ ] **Step 3: Тести кроку 4.** Дії «Схвалити» (із серйозною проблемою вікно підтвердження), «Редагувати» (текст і імена), «Повернути із зауваженням», «Відхилити»; після кожної показано наступне аніме; проблема старої версії має позначку «стосується попередньої версії»; HTML у текстах джерел екрановано.
- [ ] **Step 4: Тести кроку 5.** Масова публікація бере лише аніме без опису; для решти обидва тексти й дія «Замінити» з хешем; `skipped` показано в сповіщенні; «Скасувати схвалення».
- [ ] **Step 5: Реалізувати**, прогнати `filacheck`, відкрити всі кроки в браузері у світлій і темній темах.

### Task 7: Промпти, навичка й агенти

**Files:** Modify `docs/anime-description-prompts.md`. Create навичку й трьох агентів у `.claude/` (поза git).

- [ ] **Step 1: Промпти.** Додати в промпти 1 і 2 поля `{{ЧАСТИНА}}` і `{{ПОПЕРЕДНІ_ЧАСТИНИ}}` з правилом: для «невідомо» поводитися як із продовженням. У відповідь промпту 3 додати `"text_hash"`. Додати розділ «Робота через візард»: файли заходу, їхній формат і порядок нижче.
- [ ] **Step 2: Агенти.** Тіло кожного: прочитати свій розділ не може лише автор, тому його промпт повністю в тілі агента з приміткою, що оригінал у `docs/`.

| Агент | `tools` | `model` | `effort` |
|---|---|---|---|
| `anime-description-facts` | Read, Write | sonnet | high |
| `anime-description-writer` | Write | opus | xhigh |
| `anime-description-checker` | Read, Write | opus | high |

- [ ] **Step 3: Навичка `/describe-anime {партія}`**, запускається лише користувачем:
  1. `prepare`; порожній список → сказати про це й закінчити.
  2. Для кожного аніме по черзі: `start`.
  3. Якщо `needs_facts` або зауваження стосується фактів: `stage facts`, агент фактів. `enough: false` → `submit`, наступне аніме.
  4. `stage writing`, агент тексту. У запиті лише `facts`, `names`, `conflicts`, словник, `continuation`, зауваження та шлях `draft-{n}.json`. **Тексту джерел у запиті немає.**
  5. `stage checking --draft=n`. Автоматична проблема → одразу крок 4 з `n+1`; інакше агент перевірки з хешем.
  6. `submit --draft=n`. Не прийнято → крок 4 з `n+1` і списком проблем, усього не більше трьох чернеток; третю надіслати з `--with-problems`.
  7. Помилка формату двічі поспіль → `submit --failed="…"`. Помилка «відхилено» → пропустити аніме.
  8. Наприкінці: скільки готово, скільки з проблемами, де бракує даних, і нагадати відкрити крок «Перевірка».
- [ ] **Step 4: Перевірка на одному аніме з проби**: автор справді не має доступу до читання (попросити його прочитати `task.json` і переконатися, що не може), файли з Windows читаються в контейнері від `www`.

### Task 8: Сайт і довідка

**Files:** Modify `resources/views/livewire/anime/anime-tabs.blade.php`, компонент `AnimeTabs`, `database/seeders/help/{translation,data-sources,commands}.md`. Create `public/images/help/ai-descriptions.svg`, міграцію оновлення статей. Test `AnimeTabsTest` (доповнити), `UpdateHelpArticlesTest`.

**Produces:** `AnimeDescription::publicCredits(): list<array{name: string, url: string}>`: лише ANN і Вікіпедія, на які посилається хоча б один факт.

- [ ] **Step 1: Тести сайту.** ШІ-опис → рядок із Global Constraints; факт з ANN → «Anime News Network» з посиланням на запис; факт лише з Гуртом → жодних назв; звичайний опис → рядка немає.
- [ ] **Step 2: Тести статей.** Незмінена стаття оновлюється (також із CRLF); відредагована й видалена ні; повторний запуск нічого не змінює.
- [ ] **Step 3: Реалізувати.** Міграція порівнює sha256 старого тексту (хеші записано в ній) після заміни CRLF на LF. SVG за схемою зі сторінки-макета, з власним світлим тлом і системним шрифтом; у статті звичайним Markdown `![…](/images/help/ai-descriptions.svg)`.
- [ ] **Step 4: Зібрати фронтенд**, якщо додано класи Tailwind, і видалити `public/hot`. Відкрити статтю й сторінку аніме в браузері.

### Task 9: Завершення та пробна партія

- [ ] **Step 1:** Усі тести модуля, `AnimeResourceTest`, `HelpArticleResourceTest`, `TranslateAnimeJobTest` (паралельно), Pint, PHPStan, Filacheck, архітектурна перевірка.
- [ ] **Step 2:** `descriptions:index` на локальній базі. Очікувано близько 395 аніме з двома джерелами або більше (кількість зміниться після нових зборів).
- [ ] **Step 3:** Разом із користувачем: партія з 3 аніме, серед них одне продовження, від вибору до публікації. Записати тривалість, витрату ліміту й проблеми.
- [ ] **Step 4:** Користувач вирішує щодо якості та рівнів міркування. Решту аніме без його рішення не запускати.
