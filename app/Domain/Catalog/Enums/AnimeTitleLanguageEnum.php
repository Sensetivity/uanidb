<?php

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum AnimeTitleLanguageEnum: string implements HasLabel
{
    case Chinese = 'Chinese';
    case English = 'English';
    case French = 'French';
    case German = 'German';
    case Italian = 'Italian';
    case Japanese = 'Japanese';
    case Korean = 'Korean';
    case PortugueseBrazil = 'Portuguese (Brazil)';
    case Spanish = 'Spanish';
    case Ukrainian = 'Ukrainian';

    private const MAP = [
        'japanese' => self::Japanese,
        'english' => self::English,
        'german' => self::German,
        'spanish' => self::Spanish,
        'french' => self::French,
        'portuguese (brazil)' => self::PortugueseBrazil,
        'italian' => self::Italian,
        'chinese' => self::Chinese,
        'korean' => self::Korean,
        'ukrainian' => self::Ukrainian,
    ];

    public static function fromString(string $type): ?self
    {
        return self::MAP[strtolower($type)] ?? null;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Chinese => 'Китайська',
            self::English => 'Англійська',
            self::French => 'Французька',
            self::German => 'Німецька',
            self::Italian => 'Італійська',
            self::Japanese => 'Японська',
            self::Korean => 'Корейська',
            self::PortugueseBrazil => 'Португальська (Бразилія)',
            self::Spanish => 'Іспанська',
            self::Ukrainian => 'Українська',
        };
    }

    /**
     * @return array<string, string> Ukrainian names by the stored language code, Ukrainian first
     */
    public static function options(): array
    {
        $options = [self::Ukrainian->toIsoCode() => self::Ukrainian->getLabel()];

        foreach (self::cases() as $language) {
            $options[$language->toIsoCode()] = $language->getLabel();
        }

        return $options;
    }

    public function toIsoCode(): string
    {
        return match ($this) {
            self::Japanese => 'ja',
            self::English => 'en',
            self::German => 'de',
            self::Spanish => 'es',
            self::French => 'fr',
            self::PortugueseBrazil => 'pt-br',
            self::Italian => 'it',
            self::Chinese => 'zh',
            self::Korean => 'ko',
            self::Ukrainian => 'uk',
        };
    }
}
