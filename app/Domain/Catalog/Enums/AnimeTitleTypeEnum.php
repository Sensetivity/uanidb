<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AnimeTitleTypeEnum: int implements HasColor, HasLabel
{
    case Jikan    = 5;
    case Main     = 1;
    case Manual   = 6;
    case Official = 2;
    case Short    = 4;
    case Syn      = 3;

    /**
     * Types a person can choose. Titles of the MAL type belong to the import, which replaces them.
     *
     * @return array<int, string>
     */
    public static function editableOptions(): array
    {
        $options = [];

        foreach ([self::Manual, self::Official, self::Main, self::Syn, self::Short] as $type) {
            $options[$type->value] = $type->getLabel();
        }

        return $options;
    }

    public static function fromAniDbType(string $type): self
    {
        return match (strtolower($type)) {
            'main'     => self::Main,
            'official' => self::Official,
            'syn'      => self::Syn,
            'short'    => self::Short,
            default    => self::Syn,
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Main => 'emerald',
            self::Official => 'info',
            self::Syn => 'gray',
            self::Short => 'cyan',
            self::Jikan => 'purple',
            self::Manual => 'teal',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Main     => 'Основна',
            self::Official => 'Офіційна',
            self::Syn      => 'Синонім',
            self::Short    => 'Скорочення',
            self::Jikan    => 'MAL',
            self::Manual   => 'Вручну',
        };
    }

    /**
     * Order in which a title is chosen for display, the smallest first.
     */
    public function priority(): int
    {
        return match ($this) {
            self::Manual   => 0,
            self::Official => 1,
            self::Main     => 2,
            self::Syn      => 3,
            self::Short    => 4,
            self::Jikan    => 5,
        };
    }
}
