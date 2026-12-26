<?php

use App\Enums\AnimeRelationEnum;
use App\Enums\AnimeStatusEnum;
use App\Enums\AnimeTypeEnum;
use App\Enums\CharacterRoleEnum;
use App\Enums\EpisodeTypeEnum;
use App\Enums\SourceTypeEnum;
use App\Enums\WatchlistStatusEnum;

return [
    AnimeTypeEnum::class => [
        AnimeTypeEnum::TV => 'Серіал',
        AnimeTypeEnum::OVA => 'OVA',
        AnimeTypeEnum::MOVIE => 'Фільм',
        AnimeTypeEnum::SPECIAL => 'Спецвипуск',
        AnimeTypeEnum::ONA => 'ONA',
        AnimeTypeEnum::MUSIC => 'Кліп',
        AnimeTypeEnum::UNKNOWN => 'Невідомо',
    ],

    AnimeStatusEnum::class => [
        AnimeStatusEnum::AIRING => 'Триває',
        AnimeStatusEnum::FINISHED => 'Закінчився',
        AnimeStatusEnum::NOT_YET_AIRED => 'Ще не було',
    ],

    SourceTypeEnum::class => [
        SourceTypeEnum::ORIGINAL => 'Оригінал',
        SourceTypeEnum::MANGA => 'Манґа',
        SourceTypeEnum::FOUR_KOMA_MANGA => 'Йонком-манґа',
        SourceTypeEnum::WEB_MANGA => 'Веб-манґа',
        SourceTypeEnum::DIGITAL_MANGA => 'Цифрова-манґа',
        SourceTypeEnum::NOVEL => 'Роман',
        SourceTypeEnum::LIGHT_NOVEL => 'Ранобе',
        SourceTypeEnum::VISUAL_NOVEL => 'Візуальний роман',
        SourceTypeEnum::GAME => 'Відеогра',
        SourceTypeEnum::CARD_GAME => 'Карткова гра',
        SourceTypeEnum::BOOK => 'Книга',
        SourceTypeEnum::PICTURE_BOOK => 'Книжка-картинка',
        SourceTypeEnum::RADIO => 'Радіо',
        SourceTypeEnum::MUSIC => 'Кліп',
        SourceTypeEnum::OTHER => 'Інше',
    ],

    EpisodeTypeEnum::class => [
        EpisodeTypeEnum::REGULAR => 'Звичайний',
        EpisodeTypeEnum::RECAP => 'Компіляція',
        EpisodeTypeEnum::FILLER => 'Філер',
    ],

    CharacterRoleEnum::class => [
        CharacterRoleEnum::MAIN => 'Головний',
        CharacterRoleEnum::SUPPORTING => 'Другорядний',
        CharacterRoleEnum::BACKGROUND => 'Фоновий',
    ],

    WatchlistStatusEnum::class => [
        WatchlistStatusEnum::WATCHING => 'Дивлюся',
        WatchlistStatusEnum::COMPLETED => 'Переглянуто',
        WatchlistStatusEnum::ON_HOLD => 'Відкладено',
        WatchlistStatusEnum::DROPPED => 'Покинуто',
        WatchlistStatusEnum::PLAN_TO_WATCH => 'Планую дивитися',
    ],

    AnimeRelationEnum::class => [
        AnimeRelationEnum::SEQUEL => 'Продовження',
        AnimeRelationEnum::PREQUEL => 'Передісторія',
        AnimeRelationEnum::ALTERNATIVE => 'Альтернативна версія',
        AnimeRelationEnum::SPIN_OFF => 'Відгалуження',
        AnimeRelationEnum::ADAPTATION => 'Адаптація',
        AnimeRelationEnum::SIDE_STORY => 'Побічна історія',
        AnimeRelationEnum::SUMMARY => 'Стислий огляд',
        AnimeRelationEnum::PARENT_STORY => 'Оригінальна історія',
        AnimeRelationEnum::CHARACTER_STORY => 'Історія персонажа',
        AnimeRelationEnum::FULL_STORY => 'Повна версія',
        AnimeRelationEnum::OTHER => 'Інше'
    ],
];
