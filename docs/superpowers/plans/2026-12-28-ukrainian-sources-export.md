# Збір українських даних у JSON: план реалізації

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Зібрати назви, описи, серії, озвучку й субтитри з Гуртом, Glass Moon та AniTube у JSON єдиного формату з усіма варіантами перекладу.

**Architecture:** Провайдер на кожне джерело перелічує, завантажує й розбирає сторінки в `SourceRecord`. `RecordMerger` без звернень до мережі складає записи в `AnimeEntry`. Дві команди Artisan керують збором і зведенням, агент Claude Code виправляє сумнівне через `overrides/`.

**Tech Stack:** PHP 8.6, Laravel 13, `Http` facade, `Dom\HTMLDocument`, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-28-ukrainian-sources-export-design.md`

## Global Constraints

- Нічого не писати в базу; `animes` і `anime_titles` лише читати через `Model::query()`.
- Нових залежностей не додавати. Не комітити: коміт лише на прохання користувача.
- Чого немає в джерелі, те `null` або `[]`. Поля завжди всі й у тому самому порядку.
- Логін, пароль і cookie не потрапляють у git, логи, винятки та JSON.
- Пауза 2 с між запитами до одного сайту. 403/429 зупиняє джерело. Одна повторна спроба на 5xx або мережеву помилку.
- Сторінки з `robots.txt` не відкривати, крім `login.php`.
- У тестах вигадані тексти, розмітка як на сайтах. Код англійською, повідомлення команд англійською (як у наявних командах), `message` попереджень українською.
- Тести: `docker compose exec -T -u www app php artisan test --compact --filter=…`. Після змін PHP: `vendor/bin/pint --dirty --format agent` і `vendor/bin/phpstan analyse`.

## Review Focus

- Тема Гуртом без технічного блоку: `has_*` дорівнює `null`, а не `false` (задача 3).
- «Сезон 4, 1-24 з ???»: сезон лише 4, `episodes_total` `null` (задача 1).
- Перелік серій «1-12» без назв: `episodes` порожній, а не серія 1 з назвою «12» (задача 3).
- Ремейк з тією самою назвою (Ranma 1/2 1989 і 2024) не зливається через сторінку з кількома сезонами (задача 6).
- Пошкоджений JSON у `overrides/` називає файл у помилці, а не ігнорується мовчки (задача 2).

## Структура файлів

```
app/Enums/                      UkDataSourceEnum, DubTypeEnum, SubtitleKindEnum, DataWarningLevelEnum
app/Contracts/Services/UkrainianData/SourceProvider.php
app/Services/UkrainianData/
  Dto/                          PageRef, RawPage, SourceRecord, AudioTrack, SubtitleTrack, EpisodeTitle, RecordWarning, AnimeEntry, ParsedTitle
  Providers/                    TolokaProvider, GlassMoonProvider, AniTubeProvider
  Support/                      TitleParser, TextNormalizer, HtmlText, SourceHttpClient
  RecordStore.php  RecordMerger.php  DatabaseMatcher.php  UkrainianDataService.php
app/Console/Commands/           FetchUkrainianDataCommand, BuildUkrainianDataCommand
.claude/agents/ukrainian-anime-data.md
```

---

### Task 1: Назви та порівняння тексту

**Files:** Create `Support/TitleParser.php`, `Support/TextNormalizer.php`, `Dto/ParsedTitle.php`; Test `tests/Unit/UkrainianData/TitleParserTest.php`, `TextNormalizerTest.php`

**Produces:**
- `TitleParser::parse(string $title): ParsedTitle` з полями `titlesUk`, `titlesOriginal`, `yearFrom`, `yearTo`, `seasons`, `episodesAvailable`, `episodesTotal`, `type` (`?AnimeTypeEnum`)
- `TextNormalizer::titleKey(string): string` (без сезону, регістру, розділових знаків, пробілів), `variantKey(string): string`, `seasonIn(string): ?int`

- [ ] **Step 1: Тести.** Data provider для `parse`:

| Вхід | uk | original | роки | сезони | є / усього |
|---|---|---|---|---|---|
| `Багряна маска (Сезон 1; серії 01-12 з 24) / Shuiro no Kamen (Season 1) (2026) WEB-DL 1080p Ukr/Jap \| Sub Ukr` | Багряна маска | Shuiro no Kamen | 2026 | 1 | 12 / 24 |
| `Весілля світлячків (1 сезон) \| Hotaru no Yomeiri (1 season)(10 із 12) WEB-DL Ukr/jap` | Весілля світлячків | Hotaru no Yomeiri | null | 1 | 10 / 12 |
| `Ранма 1/2 (Сезон 1,2,3) / Ranma 1/2 (Season 1,2,3) (2024-2026) WEB-DL` | Ранма 1/2 | Ranma 1/2 | 2024–2026 | 1,2,3 | null |
| `Про моє переродження в слиз (Сезон 4, 1-24 з ???) / Tensei shitara Slime Datta Ken (Season 4) (2026) WEBDLRip` | … | … | 2026 | 4 | 24 / null |
| `Бруд до бруду (Сезон 2) / Дорохедоро / Dorohedoro (Season 2) (2026)` | дві назви | Dorohedoro | 2026 | 2 | null |
| `Самурай Чамплу / Samurai Champloo / サムライチャンプルー [1-26 із 26] (2004) DVDRip` | одна | дві | 2004 | [] | 26 / 26 |
| `Toaru_Anbu_no_Item` | [] | Toaru Anbu no Item | null | [] | null |

  `titleKey('Spy x Family Season 2') === titleKey('SPY×FAMILY 2nd Season')`; `titleKey('Attack Part 2') !== titleKey('Attack')`; `variantKey('«Терези» – так.') === variantKey('"терези" - так')`.
- [ ] **Step 2:** Запустити, побачити падіння.
- [ ] **Step 3:** Реалізувати. Діапазони серій вирізати до пошуку сезонів. Назву обрізати на році або першому технічному слові (`BDRip`, `WEB-DL`, `1080p` тощо). Ділити за ` / `, `/ `, ` | `. Кирилиця в частині означає `uk`.
- [ ] **Step 4:** Тести зелені.

### Task 2: Формат і сховище

**Files:** Create чотири enum, решта `Dto/`, `RecordStore.php`; Test `tests/Unit/UkrainianData/SourceRecordTest.php`, `tests/Feature/UkrainianData/RecordStoreTest.php`

**Produces:**
- `SourceRecord::toArray(): array`, `SourceRecord::fromArray(array): self`, `SourceRecord::hash(): string` (без `fetched_at`)
- `RawPage(id, source, url, section, version, listingHtml, html, fetchedAt)`; `PageRef` те саме без `html` як обов'язкового
- `RecordStore`: `page(id)`, `putPage()`, `record(id)`, `records(): iterable`, `putRecord()`, `overrides(): array<string, array>`, `replaceAnime(iterable<AnimeEntry>)`, `putReport(array)`

- [ ] **Step 1: Тести.** Ключі `toArray()` точно в порядку специфікації; `fromArray(toArray())` дає той самий масив; `hash` не залежить від `fetched_at`; кирилиця в JSON не екранована; `replaceAnime` видаляє файли, яких немає в новому наборі, і не чіпає `overrides/`; пошкоджений `overrides/x.json` дає виняток з іменем файлу; id з `../` відхиляється.
- [ ] **Step 2:** Падіння. **Step 3:** Реалізація на `Storage::disk('local')`, корінь `uk-data`, запис через тимчасовий файл і `move`. **Step 4:** Зелені.

### Task 3: Гуртом

**Files:** Create `SourceProvider.php`, `SourceHttpClient.php`, `HtmlText.php`, `TolokaProvider.php`; Modify `config/services.php`, `.env.example`; Test `tests/Feature/UkrainianData/TolokaProviderTest.php`, `SourceHttpClientTest.php`

**Produces:**

```php
interface SourceProvider {
    public function source(): UkDataSourceEnum;
    /** @return iterable<PageRef> */
    public function pages(): iterable;
    /** @return iterable<PageRef>|null null when the site has no usable search */
    public function search(string $query): ?iterable;
    public function reference(string $idOrUrl): PageRef;
    public function download(PageRef $reference): RawPage;
    public function parse(RawPage $page): SourceRecord;
}
```

`SourceHttpClient::get(UkDataSourceEnum, string $url, array $query = []): string`; `SourceBlockedException`, `SourceRequestException`.

- [ ] **Step 1: Тести розбору** (розмітка: `h1 a.maintitle`, `span.postbody`, `div.spoiler-wrap > .spoiler-head + .spoiler-body`):
  - звичайна сторінка: усі поля, `mal_id`, `anidb_id`, `imdb_id` з посилань поза спойлерами;
  - два сезони з вкладеними спойлерами «Сезон 1/2»: серії мають свій сезон;
  - два сезони без заголовків: попередження `episodes_not_split` рівня `review`;
  - фільм (`Тривалість: 01:25:46`): `type` `movie`, `episodes` `[]`, без попередження про серії;
  - `Серія 73 - Новий день`, `1. Назва`, `07.`, `1-12`: перші дві розпізнано, решту пропущено;
  - дві українські доріжки: `аматорський дубльований | Robota Holosom` дає `dubbed` і команду;
  - субтитри «тільки написи» та блок «Написи:»: `signs`, `has_ukrainian_subtitles` `false`;
  - немає блоків «Аудіо» й «Субтитри»: обидва `has_*` `null`;
  - два різні MAL ID: `null` і попередження `multiple_mal_ids`.
- [ ] **Step 2: Тести доступу:** вхід один раз і повторний після форми входу; друга форма входу зупиняє; 403 і 429 дають `SourceBlockedException` без повтору; 503 повторюється один раз; переліки f127/f194 проходять усі сторінки кроком 90; пошук іде на `tracker.php`; пароль відсутній у тексті винятку; `Sleep::fake()` підтверджує паузу.
- [ ] **Step 3:** Реалізувати. Cookie в кеші через `Crypt`. Конфігурація `services.ukrainian_data`: `delay` (2), `toloka.username`, `toloka.password`.
- [ ] **Step 4:** Зелені.

### Task 4: Glass Moon

**Files:** Create `GlassMoonProvider.php`; Test `tests/Feature/UkrainianData/GlassMoonProviderTest.php`

- [ ] **Step 1: Тести:** API двох категорій за `X-WP-TotalPages`, сторінка в обох категоріях один раз; `download` не робить запиту, якщо вміст уже отримано; назва `Toaru_Anbu_no_Item` + `h1` дають original + uk; «Озвучування: A, B [AniUA]» дає `members` і `team` `Glass Moon`; «Текст читали» та «Переклад та озвучення» теж; `Субтитри: тільки написи` дає `signs`; посилання `toloka.to/t690071` дає `linked_records: ["toloka-690071"]`; заголовки спойлерів `01 - Зима` дають серії; «Перелік фільмів» серій не дає; `anime-films` дає `movie`; «озвучено 1 з 12» дає 1 / 12.
- [ ] **Step 2:** Падіння. **Step 3:** Реалізація. **Step 4:** Зелені.

### Task 5: AniTube

**Files:** Create `AniTubeProvider.php`; Test `tests/Feature/UkrainianData/AniTubeProviderTest.php`

- [ ] **Step 1: Тести:** перелік до сторінки без карток або 404; версія змінюється від «Додано», але не від рейтингу чи коментарів; `D+S`, `DUB`, `SUB` дають `true/true`, `true/false`, `false/true`; `12 СУБ 12 ОЗВ (Рідний Голос) / 9 СУБ 6 ОЗВ (Inari)` дає `episodes_count` для кожної команди; «Додано СПЕШЛИ» не ламає розбір; `team_list` дає команду й учасників; оригінальна назва береться з посилання Pinterest; `ТБ-серіал` і `ONA` з `.afc--cur .afc-meta` дають тип; без картки позначка береться зі сторінки, а якщо її немає, субтитри `null`; `search` повертає `null`.
- [ ] **Step 2:** Падіння. **Step 3:** Реалізація. **Step 4:** Зелені.

### Task 6: Об'єднання

**Files:** Create `RecordMerger.php`, `DatabaseMatcher.php`; Test `tests/Unit/UkrainianData/RecordMergerTest.php`, `tests/Feature/UkrainianData/DatabaseMatcherTest.php`

**Produces:** `RecordMerger::merge(iterable $records, array $overrides): list<AnimeEntry>`; `DatabaseMatcher::match(list<AnimeEntry>): list<AnimeEntry>`

Алгоритм: (1) накласти виправлення; розкласти сторінку на частини за сезонами або `parts`; (2) об'єднати за `same_as`, MAL, AniDB; (3) додати зв'язки за посиланням, IMDb і назвою, крім пар, що суперечать; (4) у кожній зв'язаній групі без суперечностей об'єднати все; якщо суперечність є, нейтральні частини приєднати лише тоді, коли вони межують рівно з однією стороною, інакше лишити окремо з `possible_matches`. Суперечність: різні MAL ID, несумісні типи, роки з розривом понад один, `not_same_as`.

- [ ] **Step 1: Тести:** кожна з п'яти умов; кожен запобіжник зі специфікації; результат однаковий для перемішаного порядку; варіанти назв і серій зливаються за `variantKey` і впорядковані; `Hotaru no Yomeiri` і `Hotaruno Yomeiri: choitashi` окремо, але в `possible_matches`; ремейк 1989/2024; два сезони; `parts`; `override_outdated`; однакові ключі не перезаписуються; `has_*` з трьома значеннями; `numbering_conflict`.
- [ ] **Step 2: Тести бази:** рівно один збіг дає `mal_id_source` `database`; два кандидати, інший рік, інший тип або вже зайнятий ID не дають `mal_id`; `Season 2` у назві бази враховується; кількість записів у базі не змінюється.
- [ ] **Step 3:** Реалізація. **Step 4:** Зелені.

### Task 7: Команди

**Files:** Create `UkrainianDataService.php`, `FetchUkrainianDataCommand.php`, `BuildUkrainianDataCommand.php`; Test `tests/Feature/UkrainianData/UkrainianDataCommandsTest.php`

- [ ] **Step 1: Тести:** `uk-data:fetch glassmoon` створює `pages`, `records`, `anime`, `report.json`; другий запуск не завантажує незмінене; `--refresh` завантажує; `--limit=1` рахує завантажені сторінки; `--id` і `--query`; `--query` для AniTube без записів пояснює, що спершу потрібен збір; невідоме джерело й `--limit=0` дають `INVALID`; збій розбору однієї сторінки йде у звіт і не зупиняє решту; блокування одного джерела не заважає іншим, але код завершення `FAILURE`; `uk-data:build` не робить запитів; `--reparse` перечитує `pages/`; виправлення переживає повторний збір.
- [ ] **Step 2:** Падіння. **Step 3:** Реалізація з вимкненими Telescope, журналом запитів і журналом активності. **Step 4:** Зелені.

### Task 8: Агент і перевірка на справжніх сайтах

**Files:** Create `.claude/agents/ukrainian-anime-data.md`; Modify `.env` (дані для входу)

- [ ] **Step 1:** Написати агента за розділом «Агент» специфікації: інструменти `Bash, Read, Write, Grep, Glob`.
- [ ] **Step 2:** Pint, PHPStan, усі тести `UkrainianData`.
- [ ] **Step 3:** Пробний збір: 20 сторінок з кожного джерела й `--query="Hotaru no Yomeiri"` на Гуртом. Звірити з оригіналом, переглянути попередження, виправити парсер.
- [ ] **Step 4:** Перевірити, що пароля немає в `storage/app/uk-data` і `storage/logs`, а `git status` не показує зібраних даних.
