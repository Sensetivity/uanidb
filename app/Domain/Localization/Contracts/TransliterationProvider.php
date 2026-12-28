<?php

namespace App\Domain\Localization\Contracts;

use App\Domain\Localization\Enums\ScriptTypeEnum;
use App\Domain\Localization\Enums\TransliterationSystemEnum;

interface TransliterationProvider
{
    /**
     * Get the transliteration system identifier.
     */
    public function system(): TransliterationSystemEnum;

    /**
     * Transliterate text from the given script to Ukrainian.
     */
    public function transliterate(string $text, ScriptTypeEnum $script): string;
}
