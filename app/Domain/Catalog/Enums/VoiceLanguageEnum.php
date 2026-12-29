<?php

namespace App\Domain\Catalog\Enums;

use Collator;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Voice acting languages, stored as MAL spells them.
 */
enum VoiceLanguageEnum: string implements HasColor, HasLabel
{
    case English = 'English';
    case French = 'French';
    case German = 'German';
    case Hebrew = 'Hebrew';
    case Hungarian = 'Hungarian';
    case Italian = 'Italian';
    case Japanese = 'Japanese';
    case Korean = 'Korean';
    case Mandarin = 'Mandarin';
    case Portuguese = 'Portuguese';
    case Spanish = 'Spanish';

    /** @return string|array<string> */
    public static function colorFor(string $language): string|array
    {
        return self::tryFrom($language)?->getColor() ?? 'gray';
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Japanese => 'violet',
            self::English => 'info',
            self::Korean => 'teal',
            self::Mandarin => 'orange',
            self::French => 'indigo',
            self::German => 'primary',
            self::Hebrew => 'sky',
            self::Hungarian => 'purple',
            self::Italian => 'emerald',
            self::Portuguese => 'lime',
            self::Spanish => 'fuchsia',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::English => 'Англійська',
            self::French => 'Французька',
            self::German => 'Німецька',
            self::Hebrew => 'Іврит',
            self::Hungarian => 'Угорська',
            self::Italian => 'Італійська',
            self::Japanese => 'Японська',
            self::Korean => 'Корейська',
            self::Mandarin => 'Китайська (мандарин)',
            self::Portuguese => 'Португальська',
            self::Spanish => 'Іспанська',
        };
    }

    /**
     * Ukrainian name of a stored language. Unknown languages stay unchanged.
     */
    public static function labelFor(string $language): string
    {
        return self::tryFrom($language)?->getLabel() ?? $language;
    }

    /**
     * Filter options for the given stored languages, in Ukrainian alphabetical order.
     *
     * @param array<string> $languages
     * @return array<string, string>
     */
    public static function optionsFor(array $languages): array
    {
        $options = array_combine($languages, array_map(self::labelFor(...), $languages));
        (new Collator('uk_UA'))->asort($options);

        return $options;
    }
}
