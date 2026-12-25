# Сторінки персонажів, людей та епізодів: план

**Дизайн:** `docs/superpowers/specs/2026-12-26-people-characters-admin-pages-design.md`
**Виконання:** у цій сесії, за тестами. Без міграцій і без комітів.

- [x] **1. Зв'язки.** `id` у pivot для `Person::animes()`, `Person::voicedCharacters()`, `Character::voiceActors()`; `allowDuplicates()` у трьох RelationManager; колонка аніме в озвучених персонажах. Тест: від'єднання однієї ролі лишає іншу.
- [x] **2. Списки.** Колонки, пошук і фільтри; спільні фільтри біографії та даних MAL у `App\Filament\Concerns\HasProfileDetailsFilters`. Тести: вміст колонок, кожен фільтр, пошук японською.
- [x] **3. Картки.** Біографія без Markdown, `details_synced_at`, підрахунок різних аніме та персонажів.
- [x] **4. Епізоди.** Номер, сортування, масова дія; `ImportAniDbEpisodeTitlesJob` приймає `?array $episodeIds`. Тести: вибрані епізоди, пропуск аніме без AniDB ID.
- [x] **5. Перевірка.** Пов'язані тести, Pint, FilaCheck, PHPStan, перегляд сторінок на справжніх даних.
