<?php

namespace App\Domain\Localization\Enums;

enum ScriptTypeEnum: string
{
    case Hiragana = 'hiragana';
    case Katakana = 'katakana';
    case Romaji = 'romaji';
}
