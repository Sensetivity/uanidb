<?php

namespace App\Domain\Catalog\Enums;

use Collator;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum PersonJobPosition: int implements HasColor, HasDescription, HasLabel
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
     * MAL spellings that cannot be made from a case name.
     */
    private const array MAL_SPELLINGS = [
        '2nd Key Animation' => self::SECOND_KEY_ANIMATION,
        'ADR Director' => self::ADR_DIRECTOR,
        'Assistant Production Coordinat' => self::ASSISTANT_PRODUCTION_COORDINATOR,
        'Co-Director' => self::CO_DIRECTOR,
        'Co-Producer' => self::CO_PRODUCER,
        'Director of Photography' => self::DIRECTOR_OF_PHOTOGRAPHY,
        'In-Between Animation' => self::IN_BETWEEN_ANIMATION,
        'Post-Production Assistant' => self::POST_PRODUCTION_ASSISTANT,
        'Re-Recording Mixing' => self::RE_RECORDING_MIXING,
    ];

    /**
     * What the role stored as MAL spells it means. Unknown roles have no description.
     */
    public static function descriptionFor(string $role): ?string
    {
        return self::fromMal($role)?->getDescription();
    }

    public static function fromMal(string $role): ?self
    {
        $name = strtoupper(str_replace([' ', '-'], '_', $role));

        return self::MAL_SPELLINGS[$role] ?? array_column(self::cases(), null, 'name')[$name] ?? null;
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::DIRECTOR, self::ASSISTANT_DIRECTOR, self::CO_DIRECTOR, self::EPISODE_DIRECTOR,
            self::SERIES_PRODUCTION_DIRECTOR, self::STORYBOARD => 'indigo',
            self::CREATOR, self::ORIGINAL_CREATOR, self::SCREENPLAY, self::SCRIPT, self::SERIES_COMPOSITION => 'violet',
            self::ANIMATION_CHECK, self::ANIMATION_DIRECTOR, self::ASSISTANT_ANIMATION_DIRECTOR,
            self::CHIEF_ANIMATION_DIRECTOR, self::IN_BETWEEN_ANIMATION, self::KEY_ANIMATION, self::SECOND_KEY_ANIMATION,
            self::PRINCIPLE_DRAWING, self::LAYOUT => 'info',
            self::ART_DIRECTOR, self::BACKGROUND_ART, self::CHARACTER_DESIGN, self::ORIGINAL_CHARACTER_DESIGN,
            self::MECHANICAL_DESIGN, self::COLOR_DESIGN, self::COLOR_SETTING, self::DIGITAL_PAINT,
            self::SETTING, self::SETTING_MANAGER => 'teal',
            self::MUSIC, self::INSERTED_SONG_PERFORMANCE, self::THEME_SONG_ARRANGEMENT, self::THEME_SONG_COMPOSITION,
            self::THEME_SONG_LYRICS, self::THEME_SONG_PERFORMANCE => 'fuchsia',
            self::ADR_DIRECTOR, self::ASSISTANT_ENGINEER, self::DIALOGUE_EDITING, self::RE_RECORDING_MIXING,
            self::RECORDING, self::RECORDING_ASSISTANT, self::RECORDING_ENGINEER, self::SOUND_DIRECTOR,
            self::SOUND_EFFECTS, self::SOUND_MANAGER, self::SOUND_SUPERVISOR, self::SPOTTING => 'cyan',
            self::DIRECTOR_OF_PHOTOGRAPHY, self::EDITING, self::ONLINE_EDITING_SUPERVISION,
            self::ONLINE_EDITOR, self::POST_PRODUCTION_ASSISTANT, self::SPECIAL_EFFECTS => 'sky',
            self::CASTING_DIRECTOR, self::ASSOCIATE_CASTING_DIRECTOR => 'purple',
            self::PRODUCER, self::ASSISTANT_PRODUCER, self::ASSOCIATE_PRODUCER, self::CHIEF_PRODUCER,
            self::CO_PRODUCER, self::EXECUTIVE_PRODUCER, self::PLANNING_PRODUCER => 'emerald',
            self::ASSISTANT_PRODUCTION_COORDINATOR, self::PLANNING, self::PRODUCTION_ASSISTANT,
            self::PRODUCTION_COORDINATION, self::PRODUCTION_MANAGER, self::PUBLICITY => 'slate',
        };
    }

    /**
     * What a person in this role does, in one sentence.
     *
     * Sources:
     * - https://kanzenshuu.com/animation-production/positions-and-roles (describes Toei Animation)
     * - https://blog.sakugabooru.com/glossary/ (pages 1 and 2)
     * - https://www.animenewsnetwork.com/feature/2016-03-16/your-ultimate-guide-to-anime-ending-credits-part-i/.99852
     * - https://www.animenewsnetwork.com/feature/2016-08-17/your-ultimate-guide-to-anime-ending-credits-part-iv/.105472
     * - https://animecorner.me/the-different-roles-of-animation-directors-in-anime
     * - https://en.wikipedia.org/wiki/Wikipedia:WikiProject_Japan/Film_credits_glossary (Mechanical Design, songs)
     *
     * These sources do not explain the following roles, so their descriptions rest on general knowledge:
     * ADR Director, Animation Check, Principle Drawing, Setting, Setting Manager, Spotting, Re-Recording Mixing,
     * Executive, Associate, Chief, Co- and Planning Producer, Co-Director, Series Production Director,
     * Production Coordination and its assistant, Casting Director and its associate, Dialogue Editing, Sound Manager,
     * Sound Supervisor, Recording Engineer, Recording Assistant, Assistant Engineer, Post-Production Assistant.
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::ADR_DIRECTOR => 'Керує записом іншомовного дубляжу та грою акторів.',
            self::ANIMATION_CHECK => 'Перевіряє готові малюнки на помилки перед наступним етапом.',
            self::ANIMATION_DIRECTOR => 'Виправляє ключові малюнки епізоду, щоб стиль і якість були однаковими.',
            self::ART_DIRECTOR => 'Відповідає за вигляд фонів і керує художниками, які їх малюють.',
            self::ASSISTANT_ANIMATION_DIRECTOR => 'Допомагає режисеру анімації виправляти малюнки.',
            self::ASSISTANT_DIRECTOR => 'Допомагає режисеру з постановкою та поточною роботою.',
            self::ASSISTANT_ENGINEER => 'Допомагає звукоінженеру на студії.',
            self::ASSISTANT_PRODUCER => 'Допомагає продюсеру й стежить за графіком.',
            self::ASSISTANT_PRODUCTION_COORDINATOR => 'Допомагає узгоджувати роботу учасників виробництва.',
            self::ASSOCIATE_CASTING_DIRECTOR => 'Разом із кастинг-директором добирає акторів озвучення.',
            self::ASSOCIATE_PRODUCER => 'Бере на себе частину обов’язків продюсера.',
            self::BACKGROUND_ART => 'Малює фони, на яких відбувається дія.',
            self::CASTING_DIRECTOR => 'Добирає акторів озвучення на ролі.',
            self::CHARACTER_DESIGN => 'Створює зразки персонажів, за якими їх малюють аніматори.',
            self::CHIEF_ANIMATION_DIRECTOR => 'Стежить за єдиним стилем малюнка та роботою режисерів анімації.',
            self::CHIEF_PRODUCER => 'Очолює продюсерську групу проєкту.',
            self::COLOR_DESIGN => 'Визначає основну палітру кольорів аніме.',
            self::COLOR_SETTING => 'Призначає кольори персонажам і предметам у сценах.',
            self::CO_DIRECTOR => 'Ділить режисерську роботу з головним режисером.',
            self::CO_PRODUCER => 'Ділить обов’язки продюсера з іншими продюсерами.',
            self::CREATOR => 'Придумав ідею твору.',
            self::DIALOGUE_EDITING => 'Чистить і зводить записані репліки.',
            self::DIGITAL_PAINT => 'Розфарбовує готові малюнки на комп’ютері.',
            self::DIRECTOR => 'Відповідає за аніме загалом і ухвалює головні творчі рішення.',
            self::DIRECTOR_OF_PHOTOGRAPHY => 'Керує зведенням малюнків, фонів та ефектів у готовий кадр.',
            self::EDITING => 'Складає готові сцени разом і підганяє їхню тривалість.',
            self::EPISODE_DIRECTOR => 'Керує створенням окремого епізоду за задумом режисера.',
            self::EXECUTIVE_PRODUCER => 'Представляє керівництво компанії та відповідає за проєкт на найвищому рівні.',
            self::INSERTED_SONG_PERFORMANCE => 'Виконує пісню, що звучить усередині епізоду.',
            self::IN_BETWEEN_ANIMATION => 'Малює проміжні кадри між ключовими, щоб рух був плавним.',
            self::KEY_ANIMATION => 'Малює ключові пози, які визначають рух у сцені.',
            self::LAYOUT => 'Розробляє побудову кадру: розташування персонажів, фон і рух камери.',
            self::MECHANICAL_DESIGN => 'Розробляє вигляд роботів, машин та іншої техніки.',
            self::MUSIC => 'Пише фонову музику.',
            self::ONLINE_EDITING_SUPERVISION => 'Керує остаточним складанням відео та звуку.',
            self::ONLINE_EDITOR => 'Зводить відео та звук в остаточну версію.',
            self::ORIGINAL_CHARACTER_DESIGN => 'Намалював початковий вигляд персонажів, з якого зробили дизайн для анімації.',
            self::ORIGINAL_CREATOR => 'Створив твір, за яким зняли аніме, або його початкову ідею.',
            self::PLANNING => 'Готує проєкт до запуску: задум, план і добір головної команди.',
            self::PLANNING_PRODUCER => 'Відповідає за підготовку проєкту до початку виробництва.',
            self::POST_PRODUCTION_ASSISTANT => 'Допомагає з роботою після анімації: монтажем і звуком.',
            self::PRINCIPLE_DRAWING => 'Малює основні кадри сцени.',
            self::PRODUCER => 'Відповідає за проєкт від своєї компанії: гроші, строки та просування.',
            self::PRODUCTION_ASSISTANT => 'Збирає матеріали в художників і стежить за строками епізоду.',
            self::PRODUCTION_COORDINATION => 'Узгоджує роботу людей і студій під час виробництва.',
            self::PRODUCTION_MANAGER => 'Стежить за графіком, бюджетом і перебігом виробництва.',
            self::PUBLICITY => 'Займається рекламою та зв’язками з громадськістю.',
            self::RECORDING => 'Записує голоси та зводить їх із музикою й ефектами.',
            self::RECORDING_ASSISTANT => 'Допомагає під час запису звуку на студії.',
            self::RECORDING_ENGINEER => 'Відповідає за технічну якість запису звуку.',
            self::RE_RECORDING_MIXING => 'Зводить голоси, музику й ефекти в остаточну звукову доріжку.',
            self::SCREENPLAY => 'Пише сценарій фільму або серіалу.',
            self::SCRIPT => 'Пише сценарії епізодів.',
            self::SECOND_KEY_ANIMATION => 'Доопрацьовує чорнові ключові малюнки: чистить лінії та домальовує деталі.',
            self::SERIES_COMPOSITION => 'Головний сценарист: планує сюжет серіалу й ділить його на епізоди.',
            self::SERIES_PRODUCTION_DIRECTOR => 'Керує виробництвом усього серіалу.',
            self::SETTING => 'Готує довідкові матеріали про світ аніме: місця, предмети, деталі.',
            self::SETTING_MANAGER => 'Упорядковує довідкові матеріали про світ аніме та передає їх команді.',
            self::SOUND_DIRECTOR => 'Керує озвученням і вирішує, як звучатимуть голоси, музика та ефекти.',
            self::SOUND_EFFECTS => 'Добирає і створює звукові ефекти.',
            self::SOUND_MANAGER => 'Організовує роботу над звуком.',
            self::SOUND_SUPERVISOR => 'Наглядає за роботою над звуком загалом.',
            self::SPECIAL_EFFECTS => 'Створює візуальні ефекти: вогонь, дим, блискавки, вибухи.',
            self::SPOTTING => 'Визначає, де саме мають звучати музика або репліки.',
            self::STORYBOARD => 'Малює план епізоду сцена за сценою.',
            self::THEME_SONG_ARRANGEMENT => 'Робить аранжування опенінгу або ендингу.',
            self::THEME_SONG_COMPOSITION => 'Пише музику опенінгу або ендингу.',
            self::THEME_SONG_LYRICS => 'Пише слова опенінгу або ендингу.',
            self::THEME_SONG_PERFORMANCE => 'Виконує опенінг або ендинг.',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::ADR_DIRECTOR => 'Режисер дубляжу',
            self::ANIMATION_CHECK => 'Перевірка анімації',
            self::ANIMATION_DIRECTOR => 'Режисер анімації',
            self::ART_DIRECTOR => 'Арт-директор',
            self::ASSISTANT_ANIMATION_DIRECTOR => 'Помічник режисера анімації',
            self::ASSISTANT_DIRECTOR => 'Помічник режисера',
            self::ASSISTANT_ENGINEER => 'Помічник інженера',
            self::ASSISTANT_PRODUCER => 'Помічник продюсера',
            self::ASSISTANT_PRODUCTION_COORDINATOR => 'Помічник координатора виробництва',
            self::ASSOCIATE_CASTING_DIRECTOR => 'Асоційований кастинг-директор',
            self::ASSOCIATE_PRODUCER => 'Асоційований продюсер',
            self::BACKGROUND_ART => 'Художник фонів',
            self::CASTING_DIRECTOR => 'Кастинг-директор',
            self::CHARACTER_DESIGN => 'Дизайн персонажів',
            self::CHIEF_ANIMATION_DIRECTOR => 'Головний режисер анімації',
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
            self::LAYOUT => 'Компонування кадру',
            self::MECHANICAL_DESIGN => 'Дизайн техніки',
            self::MUSIC => 'Композитор',
            self::ONLINE_EDITING_SUPERVISION => 'Нагляд за онлайн-монтажем',
            self::ONLINE_EDITOR => 'Онлайн-монтажер',
            self::ORIGINAL_CHARACTER_DESIGN => 'Оригінальний дизайн персонажів',
            self::ORIGINAL_CREATOR => 'Автор оригіналу',
            self::PLANNING => 'Планування',
            self::PLANNING_PRODUCER => 'Продюсер з планування',
            self::POST_PRODUCTION_ASSISTANT => 'Асистент постпродакшну',
            self::PRINCIPLE_DRAWING => 'Основні малюнки',
            self::PRODUCER => 'Продюсер',
            self::PRODUCTION_ASSISTANT => 'Асистент виробництва',
            self::PRODUCTION_COORDINATION => 'Координація виробництва',
            self::PRODUCTION_MANAGER => 'Керівник виробництва',
            self::PUBLICITY => 'Реклама',
            self::RECORDING => 'Звукозапис',
            self::RECORDING_ASSISTANT => 'Асистент звукозапису',
            self::RECORDING_ENGINEER => 'Інженер звукозапису',
            self::RE_RECORDING_MIXING => 'Зведення звуку',
            self::SCREENPLAY => 'Сценарій',
            self::SCRIPT => 'Сценарист',
            self::SECOND_KEY_ANIMATION => 'Друга ключова анімація',
            self::SERIES_COMPOSITION => 'Сюжетна структура серіалу',
            self::SERIES_PRODUCTION_DIRECTOR => 'Керівник виробництва серіалу',
            self::SETTING => 'Розробка сетингу',
            self::SETTING_MANAGER => 'Координатор сетингу',
            self::SOUND_DIRECTOR => 'Режисер звуку',
            self::SOUND_EFFECTS => 'Звукові ефекти',
            self::SOUND_MANAGER => 'Координатор звуку',
            self::SOUND_SUPERVISOR => 'Супервайзер звуку',
            self::SPECIAL_EFFECTS => 'Спецефекти',
            self::SPOTTING => 'Спотинг',
            self::STORYBOARD => 'Розкадрування',
            self::THEME_SONG_ARRANGEMENT => 'Аранжування головної пісні',
            self::THEME_SONG_COMPOSITION => 'Музика головної пісні',
            self::THEME_SONG_LYRICS => 'Текст головної пісні',
            self::THEME_SONG_PERFORMANCE => 'Виконання головної пісні',
        };
    }

    /**
     * Ukrainian name of a role stored as MAL spells it. Unknown roles stay unchanged.
     */
    public static function labelFor(string $role): string
    {
        return self::fromMal($role)?->getLabel() ?? $role;
    }

    /**
     * All roles for a list, by MAL spelling.
     *
     * @return array<string, string>
     */
    public static function malOptions(): array
    {
        return self::optionsFor(array_map(static fn (self $role): string => $role->toMal(), self::cases()));
    }

    /**
     * Ukrainian names of roles stored as MAL spells them, by these spellings.
     *
     * @param array<string> $roles
     * @return array<string, string>
     */
    public static function optionsFor(array $roles): array
    {
        $options = array_combine($roles, array_map(self::labelFor(...), $roles));
        (new Collator('uk_UA'))->asort($options);

        return $options;
    }

    public function toMal(): string
    {
        $spelling = array_search($this, self::MAL_SPELLINGS, true);

        return $spelling === false ? ucwords(strtolower(str_replace('_', ' ', $this->name))) : $spelling;
    }
}
