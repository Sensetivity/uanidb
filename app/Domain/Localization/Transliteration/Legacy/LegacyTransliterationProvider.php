<?php

namespace App\Domain\Localization\Transliteration\Legacy;

use App\Domain\Localization\Contracts\TransliterationProvider;
use App\Domain\Localization\Enums\ScriptTypeEnum;
use App\Domain\Localization\Enums\TransliterationSystemEnum;

class LegacyTransliterationProvider implements TransliterationProvider
{
    private readonly LegacyTransliterationService $legacy;

    public function __construct()
    {
        $this->legacy = new LegacyTransliterationService();
    }

    public function system(): TransliterationSystemEnum
    {
        return TransliterationSystemEnum::Legacy;
    }

    public function transliterate(string $text, ScriptTypeEnum $script): string
    {
        $mapKey = match ($script) {
            ScriptTypeEnum::Romaji => 'r2ua',
            ScriptTypeEnum::Hiragana => 'h2ua',
            ScriptTypeEnum::Katakana => 'k2ua',
        };

        $this->legacy->setMap($mapKey);

        return $this->legacy->transliterate($text);
    }
}
