# Пошук аніме за будь-якою назвою в адмінці: план реалізації

> **Для агентів:** ОБОВ'ЯЗКОВА НАВИЧКА: superpowers:subagent-driven-development (рекомендовано) або superpowers:executing-plans, завдання за завданням. Кроки мають прапорці (`- [ ]`).

**Мета:** в адмінці аніме знаходиться за будь-якою його назвою, а українську назву видно в списку, загальному пошуку та полях вибору.

**Архітектура:** пошук живе в `AnimeBuilder`, вибір української назви - у моделі `Anime`, зміна позначки - у `App\Domain\Catalog\PrimaryTitle`. Усі поля вибору аніме налаштовує один клас `AnimeOptions`. Ресурси Filament лише викликають їх.

**Технології:** PHP 8.6, Laravel 13, Filament v5, MySQL 8 (тести на SQLite), PHPUnit.

**Дизайн:** `docs/superpowers/specs/2026-12-30-admin-search-by-any-title-design.md`

## Загальні обмеження

- Нічого не комітимо: коміт лише на прохання користувача. Тому кроків із комітом немає.
- Публічний сайт, `AnimeBuilder::search()` і поле `animes.title` не змінюються.
- Рівнозначні апострофи: `'`, `’`, `ʼ`, `` ` ``, `‘`.
- Порядок типів: вручну, офіційна, основна, синонім, скорочення, MAL; далі менший `id`.
- Поле вибору показує до 25 результатів і нічого не завантажує наперед.
- Тексти інтерфейсу українською, код і коментарі англійською. `Model::query()->...`, повні типи, фігурні дужки завжди.
- Artisan запускаємо як `www`: `docker compose exec -T -u www app php artisan ...`. Ніколи `migrate:fresh`, `migrate:refresh` чи `db:wipe`.
- Перед зміною коду Filament активувати навичку `filament-development`, перед тестами - `testing-best-practices`.
- SQLite не розрізняє регістр лише для латиниці, тож кирилицю в тестах шукаємо в тому самому регістрі.
- Кілька процесів тестів одночасно - кожному свій `TEST_TOKEN`.

## На що зважати

- **Запит у лапках** (`"Атака Титанів"`): шукає фразу, а не падає. Завдання 3 і 4.
- **Слова в іншому порядку** (`Титанів Атака`): аніме знаходиться. Завдання 3 і 4.
- **HTML у назві** (`<b>Назва</b>`): у полі вибору це текст, а не розмітка. Завдання 4.
- **Уже додане аніме**: поле «Додати» його не пропонує і не приймає. Завдання 4.
- **Видалили позначену назву**: одразу діє автоматичний вибір. Завдання 1.

## Файли

| Файл | Роль |
|---|---|
| `database/migrations/*_add_is_primary_to_anime_titles_table.php` | нове поле |
| `app/Domain/Catalog/PrimaryTitle.php` | поставити й зняти позначку |
| `app/Domain/Catalog/Enums/AnimeTitleTypeEnum.php` | порядок типів |
| `app/Models/AnimeTitle.php`, `app/Models/Anime.php` | правило вибору назви |
| `app/Models/Builders/AnimeBuilder.php` | пошук |
| `app/Filament/Resources/Animes/Schemas/AnimeOptions.php` | поля вибору аніме |
| ресурси Filament, перелічені в завданнях | застосування |

---

### Завдання 1. Головна назва

**Файли:**
- Створити: міграцію, `app/Domain/Catalog/PrimaryTitle.php`
- Змінити: `AnimeTitleTypeEnum.php`, `AnimeTitle.php`, `Anime.php`, `app/Domain/AnimeDescriptions/Actions/StartDescriptionAction.php`, `app/Filament/Resources/Animes/RelationManagers/TitlesRelationManager.php`
- Тести: створити `tests/Feature/Models/UkrainianTitleTest.php`; доповнити `TitlesRelationManagerTest.php`, `DescriptionCommandsTest.php`

**Інтерфейси, які дає:**
- `AnimeTitleTypeEnum::priority(): int` - 0 для `Manual`, далі `Official`, `Main`, `Syn`, `Short`, `Jikan` = 5
- `Anime::ukrainianTitles(): HasMany<AnimeTitle, $this>` - назви з `language = 'uk'`
- `Anime::ukrainianTitle(): ?string` - вибрана назва; порожні рядки пропускає. Читає зв'язок `ukrainianTitles`, тож списки мають завантажувати його через `with()`: інакше `Model::shouldBeStrict()` кине виняток
- `Anime::displayTitles(): array{0: string, 1: string|null}` - українська й `title`, або `title` і `null`, якщо української немає чи вона така сама
- `PrimaryTitle::mark(AnimeTitle $title): void`, `PrimaryTitle::clear(AnimeTitle $title): void`

- [ ] **Крок 1. Тести моделі** в `UkrainianTitleTest`:
  - `test_picks_the_title_by_type_and_then_by_age`: синонім «Перша», скорочення «Скор», офіційна «Офіційна», офіційна «Друга офіційна» → `'Офіційна'`; лише два синоніми → раніше доданий; лише скорочення й синонім → синонім
  - `test_marked_title_wins_over_any_type`: ручна «Ручна» та синонім «Обрана», `mark()` для «Обрана» → `'Обрана'`
  - `test_only_one_title_stays_marked`: `mark()` двох назв по черзі → `$anime->titles()->where('is_primary', true)->pluck('title')->all() === ['Друга']`; позначка іншого аніме не змінилася
  - `test_mark_survives_imports`: позначену назву не чіпають `TitleProcessor::sync()` та `ImportAnimeTitlesAction::handle()`; окремо для українського рядка типу `Jikan`: після `mark()` його тип `Syn`
  - `test_changing_the_language_removes_the_mark`: `update(['language' => 'en'])` → `is_primary === false`
  - `test_deleting_the_marked_title_returns_to_the_automatic_choice`
  - `test_a_title_in_another_language_cannot_be_marked`: `mark()` англійської назви → `InvalidArgumentException`
  - `test_display_titles_omit_a_missing_or_equal_ukrainian_title`: `['Атака Титанів', 'Shingeki no Kyojin']`; без української `['Monster', null]`; українська `'Monster'` → `['Monster', null]`
- [ ] **Крок 2.** `php artisan test --compact --filter=UkrainianTitleTest` → падає: немає `is_primary` і методів.
- [ ] **Крок 3. Міграція** через `make:migration add_is_primary_to_anime_titles_table`: `boolean('is_primary')->default(false)->after('source')`, у `down()` - `dropColumn`. У `AnimeTitle` додати cast `boolean` і `@property`.
- [ ] **Крок 4. Код моделі.** Методи з «Інтерфейсів». `AnimeTitle` на події `saving` скидає `is_primary`, якщо мова не `uk`: так правило діє для будь-якого місця запису.
- [ ] **Крок 5. `PrimaryTitle`.** `mark()` у `DB::transaction` бере `lockForUpdate` на рядок аніме (`withTrashed`), перечитує назву, знімає позначку з решти й ставить на неї. Рядок типу `Jikan` стає `Syn`, інакше наступний імпорт з MAL його видалить; так само вже робить редагування.
- [ ] **Крок 6.** Тест із кроку 2 → проходить.
- [ ] **Крок 7. Тести вкладки** в `TitlesRelationManagerTest`:
  - `test_marks_and_unmarks_the_primary_title`: дії `makePrimary` і `clearPrimary`; видно лише доречну з двох; у таблиці є «Головна»
  - дію `makePrimary` приховано для англійської назви, на `ViewAnime` і для видаленого аніме (доповнити наявний тест про заборону змін)
- [ ] **Крок 8. Вкладка «Назви».** Дії `makePrimary` («Зробити головною», `Heroicon::OutlinedStar`) та `clearPrimary` («Зняти позначку», `Heroicon::Star`) з `->authorize(fn (): bool => $this->canManage())`. Під позначеною назвою опис «Головна». Підказка поля «Тип»: «Якщо головну назву не вибрано, береться українська за типом: вручну, офіційна, основна, синонім, скорочення.»
- [ ] **Крок 9. Агент.** У `DescriptionCommandsTest` додати `test_task_uses_the_marked_title`: офіційна «Котячий детектив» і позначений синонім «Кіт-детектив» → `$task['title'] === 'Кіт-детектив'`. Потім у `StartDescriptionAction` видалити приватний `ukrainianTitle()` і викликати `$anime->ukrainianTitle()`.
- [ ] **Крок 10.** `--filter='UkrainianTitleTest|TitlesRelationManagerTest|DescriptionCommandsTest|TitleProcessorTest|ImportAnimeTitlesActionTest'` → усе проходить.
- [ ] **Крок 11. Локальна база.** `php artisan migrate --pretend` показує лише додавання `is_primary`; потім `php artisan migrate --no-interaction`. Якщо в списку є інші міграції, зупинитися й спитати.

---

### Завдання 2. Пошук у `AnimeBuilder`

**Файли:** змінити `app/Models/Builders/AnimeBuilder.php`; створити `tests/Feature/Models/AnimeTitleSearchTest.php`

**Інтерфейси, які дає:**
- `AnimeBuilder::searchAnyTitle(string $search): self` - `animes.title` або будь-яка `anime_titles.title`; умова завжди в дужках. Шукає переданий текст цілком: на слова таблиці й загальний пошук ділить сам Filament, а поля вибору - `AnimeOptions`
- `AnimeBuilder::searchTitleOrMalId(string $search): self` - те саме або частина `mal_id`, як зараз у списках

- [ ] **Крок 1. Тести:**
  - `test_finds_anime_by_any_title`, провайдер: `Shingeki no Kyojin`, `Атака Титанів`, `На бій проти титанів`, `Attack on Titan`, `進撃の巨人` → рівно одне аніме, `count() === 1`
  - `test_treats_all_apostrophes_as_equal`: назви «Сім’я шпигуна» і «Твоє ім`я»; кожен із 5 знаків у запиті знаходить обидві
  - `test_wildcards_are_literal`: є «100% кохання» та «Берсерк»; `%` → лише перша, `_` → жодної, `\` → жодної, `!` → жодної
  - `test_keeps_other_conditions`: `where('type', MOVIE)->searchAnyTitle('Атака')` не повертає серіал
  - `test_mal_id_is_searched_only_when_asked`: `16498` знаходить лише `searchTitleOrMalId`
- [ ] **Крок 2.** `--filter=AnimeTitleSearchTest` → падає: методів немає.
- [ ] **Крок 3. Код.** `LIKE` з явним `escape '!'`, бо SQLite не має символу екранування за замовчуванням, а `\` у MySQL і SQLite поводиться по-різному. Порядок важливий:

```php
$pattern = '%' . str_replace(["'", '’', 'ʼ', '`', '‘'], '_', str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search)) . '%';
$query->whereRaw("animes.title like ? escape '!'", [$pattern]);
```

  Назви з `anime_titles` - через `orWhereHas('titles', ...)`, щоб аніме не повторювалося. Екранування - приватний метод білдера, глобальної функції не створюємо.
- [ ] **Крок 4.** Тест → проходить. `--filter='SearchServiceTest|AnimeControllerTest'` → теж: публічний пошук не змінився.

---

### Завдання 3. Списки, загальний пошук і вкладки

**Файли:**
- Змінити: `AnimeResource.php`, `Animes/Tables/AnimesTable.php`, `Pages/CatalogQuality.php`, `AnimeDescriptionBatches/Pages/CreateDescriptionBatch.php`, `AnimeDescriptionBatches/Tables/AnimeDescriptionBatchesTable.php`, `Animes/RelationManagers/RelatedAnimeRelationManager.php`, `AnimesRelationManager.php` у Genres, Themes, Studios, Seasons, Characters, People, `Users/RelationManagers/AnimeListRelationManager.php`, `Episodes/Tables/EpisodesTable.php`, `ImportLogs/Tables/ImportLogsTable.php`, `Widgets/RecentlyImportedAnime.php`
- Тести: створити `tests/Feature/Filament/AnimeSearchTest.php`; доповнити `AnimeResourceTest.php`

**Використовує:** `searchAnyTitle()`, `searchTitleOrMalId()`, `displayTitles()`, `ukrainianTitles` із завдань 1 і 2.

- [ ] **Крок 1. Тести `AnimeSearchTest`.** Два аніме: «Spy x Family» з українською «Сім’я шпигуна» та «Monster».
  - `test_every_anime_table_finds_by_ukrainian_title`: для кожної таблиці з переліку вище `searchTable("Сім'я шпигуна")` показує потрібний запис і не показує інший
  - `test_word_order_and_quotes` для списку аніме й загального пошуку: `Титанів Атака` та `"Атака Титанів"` знаходять «Атака Титанів»; `"Титанів Атака"` - ні
  - `test_mal_id_search_still_works` для списку аніме, «Центру якості», нової партії та пов'язаних аніме
  - `test_global_search_finds_by_any_title`: `AnimeResource::getGlobalSearchResults("Сім'я шпигуна")` → один результат, заголовок «Сім’я шпигуна», у подробицях «Spy x Family»; те саме за MAL ID
- [ ] **Крок 2. Тести `AnimeResourceTest`:**
  - `test_list_shows_the_ukrainian_title_above_the_main_one`; для аніме без української опису під назвою немає
  - `test_list_does_not_query_titles_for_every_row`: кількість запитів для 2 і для 10 аніме однакова
- [ ] **Крок 3.** `--filter='AnimeSearchTest|AnimeResourceTest'` → нові тести падають.
- [ ] **Крок 4. Пошук у колонках.** Там, де є пошук за `mal_id` (список, «Центр якості», нова партія, пов'язані аніме):

```php
->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchTitleOrMalId($search))
```

  У решті вкладок і у віджеті - `searchAnyTitle`. Через зв'язок (`anime.title` в епізодах, журналі імпорту, списку користувача; `descriptions.anime` у партіях) - `whereHas(..., fn (AnimeBuilder $anime) => $anime->searchAnyTitle($search))`. У «Центрі якості» та новій партії прибрати `->searchable([...])` з таблиці, бо інакше діятимуть обидва пошуки; `searchPlaceholder` лишити.
- [ ] **Крок 5. Загальний пошук.** `getGloballySearchableAttributes()` повертає `['title']`, `applyGlobalSearchAttributeConstraint()` перевизначено на `searchTitleOrMalId()` з урахуванням `$isFirst`. Заголовок - `displayTitles()[0]`, подробиці - `['Основна назва' => ...]`, якщо друга назва є. `getGlobalSearchEloquentQuery()` довантажує `ukrainianTitles`.
- [ ] **Крок 6. Список аніме.** Колонка `title`: стан `displayTitles()[0]`, опис `displayTitles()[1]`, `limit(40)` для обох, сортування за `title`. Додати `ukrainianTitles` у `with()`.
- [ ] **Крок 7.** `--filter='AnimeSearchTest|AnimeResourceTest|CatalogQualityTest|AnimeDescriptionBatchResourceTest|RelatedAnimeRelationManagerTest'` і окремим процесом `--filter='GenreResourceTest|ThemeResourceTest|StudioResourceTest|SeasonResourceTest|ProfileListsTest|UserResourceTest|EpisodeResourceTest|ImportLogResourceTest|DashboardTest'` → усе проходить.

---

### Завдання 4. Поля вибору аніме

**Файли:**
- Створити: `app/Filament/Resources/Animes/Schemas/AnimeOptions.php`, `tests/Feature/Filament/AnimeOptionsTest.php`
- Змінити: `RelatedAnimeFields.php`, `resources/views/filament/animes/option.blade.php`, `Characters/RelationManagers/VoiceActorsRelationManager.php` (два поля), `Episodes/Schemas/EpisodeForm.php`, `Episodes/Tables/EpisodesTable.php`, `Characters/Tables/CharactersTable.php`, `AnimesRelationManager.php` у Genres, Themes, Seasons, Characters

**Інтерфейси, які дає:**
- `AnimeOptions::configure(Select $select, ?Closure $scope = null): Select` - пошук під час введення, `allowHtml()`, `preload(false)`, до 25 результатів. `$scope(AnimeBuilder $query): mixed` звужує і пошук, і допустиме значення
- `AnimeOptions::search(string $search, ?Closure $scope = null): array<int, string>` - `searchAnyTitle` або точний `mal_id`; точний збіг MAL ID перший, далі за `title` та `id`, як зараз у пов'язаних аніме. Слова ділить як Filament: `str_getcsv` із пробілом, кожне має знайтися
- `AnimeOptions::label(mixed $id, ?Closure $scope = null): ?string`

- [ ] **Крок 1. Тести:**
  - `test_search_finds_by_any_title_and_puts_the_exact_mal_id_first`
  - `test_word_order_and_quotes`: ті самі три запити, що в завданні 3
  - `test_returns_at_most_25_results`: 30 аніме → 25
  - `test_option_shows_both_titles_and_escapes_them`: назва `<b>Назва</b>` → у розмітці `&lt;b&gt;`
  - `test_pickers_do_not_load_anime_in_advance`: відкриття форми епізоду та вікон «Додати» не виконує запиту, що вибирає всі `animes`, і `getOptions()` поля порожній
  - `test_attached_anime_is_neither_offered_nor_accepted`: для жанру - немає в результатах, а відправлення його `recordId` дає помилку форми
- [ ] **Крок 2.** `--filter=AnimeOptionsTest` → падає: класу немає.
- [ ] **Крок 3. `AnimeOptions` і шаблон.** У `option.blade.php` жирним `displayTitles()[0]`, під нею друга назва, якщо є, далі наявний рядок «тип · рік · MAL». Довантажувати `media` та `ukrainianTitles`.
- [ ] **Крок 4. `RelatedAnimeFields`** перевести на `AnimeOptions`. Його нинішня перевірка значення не звужена, а повідомлення про дублікат дає `AnimeRelations`, тож після `configure()` задати `getOptionLabelUsing` без `$scope`.
- [ ] **Крок 5. Прості поля.** `VoiceActorsRelationManager` (форма й «Додати»), `EpisodeForm`: прибрати `options(...)` та `preload()`. Фільтри епізодів і персонажів: `->modifyFormFieldUsing(fn (Select $field): Select => AnimeOptions::configure($field))` і без `preload()`.
- [ ] **Крок 6. «Додати» у жанрах, темах, сезонах, персонажах.** Прибрати `preloadRecordSelect()`, додати `->recordSelect(fn (Select $select): Select => AnimeOptions::configure($select, $scope))`, де `$scope` виключає вже додані аніме: власний пошук замінює вбудований, який робив це сам.
- [ ] **Крок 7.** `--filter='AnimeOptionsTest|RelatedAnimeRelationManagerTest|SeasonResourceTest|ProfileListsTest|EpisodeResourceTest|CharacterResourceTest|GenreResourceTest|ThemeResourceTest'` → усе проходить.

---

### Завдання 5. Форма аніме та завершення

**Файли:** змінити `Animes/Schemas/AnimeForm.php`, `AnimeResourceTest.php`

- [ ] **Крок 1. Тести:**
  - `test_rejects_a_repeated_mal_id`, провайдер: звичайне й видалене аніме → помилка `mal_id` з текстом «Аніме з таким MAL ID вже є. Якщо його немає у списку, перевірте видалені.»
  - `test_saving_keeps_its_own_mal_id`: редагування без зміни MAL ID проходить
  - `test_image_url_is_limited_by_the_column`: 255 символів проходить, 256 - помилка `max`
- [ ] **Крок 2.** Запустити → перший і третій тести падають.
- [ ] **Крок 3. Код.** `mal_id`: `->unique()` і `validationMessages(['unique' => ...])`; `source_image_url`: `->maxLength(255)`.
- [ ] **Крок 4.** `--filter=AnimeResourceTest` → проходить.
- [ ] **Крок 5. Перевірка коду**, незалежні команди одночасно:
  - `vendor/bin/pint --dirty --format agent`
  - `vendor/bin/filacheck --fix --dirty` → код 0. 29 грудня він падав з `TypeError` у `CustomThemeNeededRule` на файлах Blade. Якщо впаде знову, це помилка пакета: `vendor` не правимо, у звіті так і пишемо
  - `vendor/bin/phpstan analyse` → без нових помилок
  - від root: `composer check:architecture` → без порушень
- [ ] **Крок 6. Тести ще раз.** Після `pint` і `filacheck` повторити команди з кроку 10 завдання 1, кроку 4 завдання 2, кроку 7 завдань 3 і 4.
- [ ] **Крок 7. Перевірка в браузері** на локальній адмінці, нічого зайвого не зберігаючи: у списку й загальному пошуку «Атака Титанів» та «Сім'я шпигуна»; у Steins;Gate «Зробити головною» для «Ворота Штейна», перевірити список, потім «Зняти позначку»; відкрити поле аніме в акторах озвучення.
- [ ] **Крок 8. Звіт користувачеві:** що зроблено, результати перевірок, що не закомічено.
