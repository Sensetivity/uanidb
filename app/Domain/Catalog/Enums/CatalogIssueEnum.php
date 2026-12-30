<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Icons\Heroicon;

enum CatalogIssueEnum: string
{
    case Characters = 'characters';
    case Episodes = 'episodes';
    case FailedSync = 'failed_sync';
    case Genres = 'genres';
    case Placeholder = 'placeholders';
    case Poster = 'posters';
    case Synopsis = 'synopses';
    case Translation = 'translations';
    case UkrainianTitle = 'uk_titles';

    public function actionLabel(): string
    {
        return match ($this) {
            self::Placeholder => 'Імпортувати з MAL',
            self::UkrainianTitle => 'Імпортувати назви з AniDB',
            self::Translation => 'Перекласти описи',
            self::Poster => 'Завантажити постери',
            self::Synopsis => 'Завантажити описи',
            self::Genres => 'Імпортувати жанри',
            self::Episodes => 'Імпортувати епізоди',
            self::Characters => 'Імпортувати персонажів',
            self::FailedSync => 'Переглянути історію',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Placeholder => 'gray',
            self::UkrainianTitle => 'cyan',
            self::Translation => 'violet',
            self::Poster => 'sky',
            self::Synopsis => 'indigo',
            self::Genres => 'purple',
            self::Episodes => 'info',
            self::Characters => 'teal',
            self::FailedSync => 'danger',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Placeholder => 'MAL ще не заповнив ці аніме: їх додано з файлу каталогу або знайдено у зв’язках з іншими творами. Імпорт заповнить картки й запустить завантаження епізодів, персонажів, відео та зображень.',
            self::UkrainianTitle => 'Для імпорту українських назв потрібен AniDB ID. Наявні назви залишаться без змін.',
            self::Translation => 'Є оригінальний опис. DeepL перекладе лише опис аніме та використає ліміт символів.',
            self::Poster => 'У картці немає ні головного постера, ні посилання на нього. З MAL буде додано посилання на зображення.',
            self::Synopsis => 'З MAL буде додано оригінальний опис зі збереженням українського перекладу.',
            self::Genres => 'З MAL буде додано жанри для карток без жодного жанру.',
            self::Episodes => 'Показ уже розпочався або завершився, а списку епізодів немає. Фільми до цієї категорії не входять.',
            self::Characters => 'У картці немає персонажів. Імпорт додасть персонажів та їхніх акторів озвучення.',
            self::FailedSync => 'Відкрийте історію аніме, щоб перевірити причину збою перед повторним імпортом.',
        };
    }

    /** @return list<self> */
    public static function displayOrder(): array
    {
        return [
            self::Placeholder, self::UkrainianTitle, self::Translation,
            self::Poster, self::Synopsis, self::Genres,
            self::Episodes, self::Characters, self::FailedSync,
        ];
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Placeholder => Heroicon::OutlinedRectangleStack,
            self::UkrainianTitle => Heroicon::OutlinedGlobeAlt,
            self::Translation => Heroicon::OutlinedLanguage,
            self::Poster => Heroicon::OutlinedPhoto,
            self::Synopsis => Heroicon::OutlinedDocumentText,
            self::Genres => Heroicon::OutlinedTag,
            self::Episodes => Heroicon::OutlinedFilm,
            self::Characters => Heroicon::OutlinedUserGroup,
            self::FailedSync => Heroicon::OutlinedExclamationTriangle,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Placeholder => 'Незаповнені картки',
            self::UkrainianTitle => 'Без української назви',
            self::Translation => 'Описи до перекладу',
            self::Poster => 'Без постера',
            self::Synopsis => 'Без оригінального опису',
            self::Genres => 'Без жанрів',
            self::Episodes => 'Без епізодів',
            self::Characters => 'Без персонажів',
            self::FailedSync => 'Помилки синхронізації',
        };
    }
}
