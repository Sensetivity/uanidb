Команди запускаються в контейнері від користувача `www`:

`docker compose exec -u www app php artisan НАЗВА`

Запуск від іншого користувача створює файли, які сайт потім не може змінити.

## Аніме

| Команда | Коли потрібна |
|---|---|
| `import:anime 9253 --queue --translate` | Додати одне аніме з перекладом |
| `import:anime 9253 --force` | Оновити наявне аніме |
| `import:seasonal 2026 fall` | Додати аніме сезону |
| `import:top --type=tv --pages=2` | Додати аніме з рейтингу |
| `anime:sync --dry-run` | Подивитися, що потребує оновлення |

## Окремі частини

| Команда | Коли потрібна |
|---|---|
| `import:episodes 9253` | Повторити імпорт епізодів |
| `import:characters 9253` | Повторити імпорт персонажів і персоналу |
| `import:download-images 9253` | Завантажити зображення |
| `import:details --limit=50` | Довантажити деталі карток |
| `import:details --studios` | Довантажити описи й логотипи студій |
| `seasons:refresh --dry-run` | Перевірити зміни сезонів без збереження |

## Українською

| Команда | Коли потрібна |
|---|---|
| `anidb:import-titles --all` | Українські назви аніме з AniDB |
| `anidb:import-episodes 9253` | Українські назви епізодів з AniDB |
| `translate:anime --untranslated` | Перекласти описи без перекладу |
| `translate:episodes --untranslated` | Перекласти епізоди без перекладу |

Число в прикладах – MAL ID. Виняток: команди `translate` приймають ID аніме в нашій базі.

## Чого не можна робити

Команди `migrate:fresh`, `migrate:refresh` і `db:wipe` видаляють усі дані. Для змін у структурі бази є лише `migrate`.
