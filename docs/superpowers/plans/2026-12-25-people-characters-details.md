# Деталі персонажів і людей з MAL: план

**Мета:** заповнити порожні біографії, імена японською та дати народження порціями за розкладом і кнопкою в адмінці.
**Дизайн:** `docs/superpowers/specs/2026-12-25-people-characters-details-design.md`
**Виконання:** у цій сесії, за тестами. Без комітів: їх робимо лише за окремою командою.

## Обмеження

- Лише порожні поля; ручні правки не змінюються.
- `php artisan migrate` тільки вперед. Жодних `fresh`, `refresh`, `wipe`.
- Без записів у `import_logs`.

## На що звернути увагу

- Адмін редагує картку під час запиту до MAL: перечитуємо її перед записом.
- MAL віддає сторінку блокування з кодом 200: три помилки поспіль зупиняють порцію, картки лишаються необробленими.
- HTML-сутності в біографії декодуються.
- Картка зі збоєм розбору не має щоразу займати початок порції.
- Перерваний запуск не має блокувати розклад на добу: блокування діє 30 хвилин.

## Завдання 1. Дані з MAL

- [x] Тест `JikanAnimeDataProviderTest`: поля персонажа й людини, `null` для 404.
- [x] `App\Dto\ProfileDetailsDto(?string $about, ?string $japaneseName, ?CarbonInterface $birthDate)`.
- [x] `AnimeDataProvider::getCharacterDetails(int $id): ?ProfileDetailsDto` і `getPersonDetails(int $id): ?ProfileDetailsDto`.

## Завдання 2. База та порції

- [x] Міграція: `details_synced_at` (nullable, індекс) у `characters` і `people`.
- [x] `CharacterBuilder::pendingDetails()`, `PersonBuilder::pendingDetails()`, `PersonBuilder::withKeyRoles()`.
- [x] `ProfileDetailsImporter::import(Character|Person $record): bool` і `importBatch(int $limit): array{processed: int, failed: int, stopped: bool}`.
- [x] Команда `import:details {--limit=100}` і розклад кожні 5 хвилин.
- [x] Тести `ImportDetailsCommandTest`: порядок, склад, ручні дані, 404, збій розбору, зупинка після трьох помилок.

## Завдання 3. Адмінка

- [x] `ImportProfileDetailsJob(Character|Person $record)` з лімітом запитів Jikan.
- [x] `UpdateProfileDetailsAction` і `UpdateProfileDetailsBulkAction` на сторінках персонажів і людей.
- [x] Тести дій у `ProfileDetailsActionsTest`.

## Завдання 4. Перевірка

- [x] Пов'язані тести, Pint, FilaCheck, PHPStan.
- [x] Міграція на робочій базі та `import:details --limit=5`.
