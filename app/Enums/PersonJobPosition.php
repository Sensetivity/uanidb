<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PersonJobPosition: int implements HasLabel
{
    case ADR_DIRECTOR = 47;
    case ANIMATION_CHECK = 18;
    case ANIMATION_DIRECTOR = 13;
    case ART_DIRECTOR = 11;
    case ASSISTANT_ANIMATION_DIRECTOR = 68;
    case ASSISTANT_DIRECTOR = 19;
    case ASSISTANT_ENGINEER = 52;
    case ASSISTANT_PRODUCER = 50;
    case ASSISTANT_PRODUCTION_COORDINATOR = 53;
    case ASSOCIATE_CASTING_DIRECTOR = 54;
    case ASSOCIATE_PRODUCER = 20;
    case BACKGROUND_ART = 21;
    case CASTING_DIRECTOR = 55;
    case CHARACTER_DESIGN = 10;
    case CHIEF_ANIMATION_DIRECTOR = 12;
    case CHIEF_PRODUCER = 56;
    case CO_DIRECTOR = 48;
    case CO_PRODUCER = 57;
    case COLOR_DESIGN = 22;
    case COLOR_SETTING = 23;
    case CREATOR = 9;
    case DIALOGUE_EDITING = 58;
    case DIGITAL_PAINT = 24;
    case DIRECTOR = 2;
    case DIRECTOR_OF_PHOTOGRAPHY = 15;
    case EDITING = 25;
    case EPISODE_DIRECTOR = 5;
    case EXECUTIVE_PRODUCER = 16;
    case IN_BETWEEN_ANIMATION = 26;
    case INSERTED_SONG_PERFORMANCE = 59;
    case KEY_ANIMATION = 27;
    case LAYOUT = 70;
    case MECHANICAL_DESIGN = 14;
    case MUSIC = 6;
    case ONLINE_EDITING_SUPERVISION = 28;
    case ONLINE_EDITOR = 29;
    case ORIGINAL_CHARACTER_DESIGN = 8;
    case ORIGINAL_CREATOR = 7;
    case PLANNING = 30;
    case PLANNING_PRODUCER = 31;
    case POST_PRODUCTION_ASSISTANT = 60;
    case PRINCIPLE_DRAWING = 69;
    case PRODUCER = 51;
    case PRODUCTION_ASSISTANT = 61;
    case PRODUCTION_COORDINATION = 62;
    case PRODUCTION_MANAGER = 32;
    case PUBLICITY = 33;
    case RE_RECORDING_MIXING = 64;
    case RECORDING = 34;
    case RECORDING_ASSISTANT = 35;
    case RECORDING_ENGINEER = 65;
    case SCREENPLAY = 71;
    case SCRIPT = 3;
    case SECOND_KEY_ANIMATION = 17;
    case SERIES_COMPOSITION = 72;
    case SERIES_PRODUCTION_DIRECTOR = 36;
    case SETTING = 37;
    case SETTING_MANAGER = 38;
    case SOUND_DIRECTOR = 39;
    case SOUND_EFFECTS = 40;
    case SOUND_MANAGER = 41;
    case SOUND_SUPERVISOR = 66;
    case SPECIAL_EFFECTS = 42;
    case SPOTTING = 67;
    case STORYBOARD = 4;
    case THEME_SONG_ARRANGEMENT = 43;
    case THEME_SONG_COMPOSITION = 44;
    case THEME_SONG_LYRICS = 45;
    case THEME_SONG_PERFORMANCE = 46;

    /**
     * MAL spellings that do not match a case name.
     */
    private const array MAL_SPELLINGS = [
        '2nd Key Animation' => self::SECOND_KEY_ANIMATION,
        'Assistant Production Coordinat' => self::ASSISTANT_PRODUCTION_COORDINATOR,
    ];

    public static function fromMal(string $role): ?self
    {
        $name = strtoupper(str_replace([' ', '-'], '_', $role));

        return self::MAL_SPELLINGS[$role] ?? array_column(self::cases(), null, 'name')[$name] ?? null;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::ADR_DIRECTOR => 'Режисер ADR',
            self::ANIMATION_CHECK => 'Перевірка анімації',
            self::ANIMATION_DIRECTOR => 'Директор анімації',
            self::ART_DIRECTOR => 'Арт-директор',
            self::ASSISTANT_ANIMATION_DIRECTOR => 'Помічник директора анімації',
            self::ASSISTANT_DIRECTOR => 'Помічник режисера',
            self::ASSISTANT_ENGINEER => 'Помічник інженера',
            self::ASSISTANT_PRODUCER => 'Помічник продюсера',
            self::ASSISTANT_PRODUCTION_COORDINATOR => 'Помічник координатора виробництва',
            self::ASSOCIATE_CASTING_DIRECTOR => 'Асоційований директор кастингу',
            self::ASSOCIATE_PRODUCER => 'Асоційований продюсер',
            self::BACKGROUND_ART => 'Художник фонів',
            self::CASTING_DIRECTOR => 'Директор кастингу',
            self::CHARACTER_DESIGN => 'Дизайн персонажів',
            self::CHIEF_ANIMATION_DIRECTOR => 'Головний директор анімації',
            self::CHIEF_PRODUCER => 'Головний продюсер',
            self::COLOR_DESIGN => 'Розробка колірної гами',
            self::COLOR_SETTING => 'Колірне оформлення',
            self::CO_DIRECTOR => 'Співрежисер',
            self::CO_PRODUCER => 'Співпродюсер',
            self::CREATOR => 'Творець',
            self::DIALOGUE_EDITING => 'Монтаж діалогів',
            self::DIGITAL_PAINT => 'Цифрове розфарбовування',
            self::DIRECTOR => 'Режисер',
            self::DIRECTOR_OF_PHOTOGRAPHY => 'Оператор-постановник',
            self::EDITING => 'Монтаж',
            self::EPISODE_DIRECTOR => 'Режисер епізоду',
            self::EXECUTIVE_PRODUCER => 'Виконавчий продюсер',
            self::INSERTED_SONG_PERFORMANCE => 'Виконання вставної пісні',
            self::IN_BETWEEN_ANIMATION => 'Проміжна анімація',
            self::KEY_ANIMATION => 'Ключова анімація',
            self::LAYOUT => 'Компонування',
            self::MECHANICAL_DESIGN => 'Дизайн механіки',
            self::MUSIC => 'Композитор',
            self::ONLINE_EDITING_SUPERVISION => 'Нагляд за онлайн-монтажем',
            self::ONLINE_EDITOR => 'Онлайн-монтажер',
            self::ORIGINAL_CHARACTER_DESIGN => 'Оригінальний дизайн персонажів',
            self::ORIGINAL_CREATOR => 'Оригінальний творець',
            self::PLANNING => 'Планування',
            self::PLANNING_PRODUCER => 'Продюсер з планування',
            self::POST_PRODUCTION_ASSISTANT => 'Асистент постпродакшну',
            self::PRINCIPLE_DRAWING => 'Базові моделі персонажів',
            self::PRODUCER => 'Продюсер',
            self::PRODUCTION_ASSISTANT => 'Асистент виробництва',
            self::PRODUCTION_COORDINATION => 'Координація виробництва',
            self::PRODUCTION_MANAGER => 'Керівник виробництва',
            self::PUBLICITY => 'Реклама',
            self::RECORDING => 'Запис',
            self::RECORDING_ASSISTANT => 'Асистент запису',
            self::RECORDING_ENGINEER => 'Інженер звукозапису',
            self::RE_RECORDING_MIXING => 'Зведення перезапису',
            self::SCREENPLAY => 'Кіносценарій',
            self::SCRIPT => 'Сценарист',
            self::SECOND_KEY_ANIMATION => 'Вторинна ключова анімація',
            self::SERIES_COMPOSITION => 'Композиція серіалу',
            self::SERIES_PRODUCTION_DIRECTOR => 'Керівник виробництва серіалу',
            self::SETTING => 'Розробка світу',
            self::SETTING_MANAGER => 'Керівник розробки світу',
            self::SOUND_DIRECTOR => 'Звукорежисер',
            self::SOUND_EFFECTS => 'Звукові ефекти',
            self::SOUND_MANAGER => 'Звуковий координатор',
            self::SOUND_SUPERVISOR => 'Супервайзер звуку',
            self::SPECIAL_EFFECTS => 'Спецефекти',
            self::SPOTTING => 'Споттінг',
            self::STORYBOARD => 'Розкадровка',
            self::THEME_SONG_ARRANGEMENT => 'Аранжування тематичної пісні',
            self::THEME_SONG_COMPOSITION => 'Композиція тематичної пісні',
            self::THEME_SONG_LYRICS => 'Текст тематичної пісні',
            self::THEME_SONG_PERFORMANCE => 'Виконання тематичної пісні',
        };
    }

    /**
     * Ukrainian name of a role stored as MAL spells it. Unknown roles stay unchanged.
     */
    public static function labelFor(string $role): string
    {
        return self::fromMal($role)?->getLabel() ?? $role;
    }
}
