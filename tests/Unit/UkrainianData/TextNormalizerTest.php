<?php

namespace Tests\Unit\UkrainianData;

use App\Services\UkrainianData\Support\TextNormalizer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    #[TestWith(['Name Season 2', 2])]
    #[TestWith(['Name 3rd Season', 3])]
    #[TestWith(['Name Final Season', null])]
    #[TestWith(['Name Part 2', null])]
    public function test_season_is_read_from_a_name(string $name, ?int $season): void
    {
        $this->assertSame($season, TextNormalizer::seasonIn($name));
    }

    #[TestWith(['Spy x Family Season 2', 'SPY×FAMILY 2nd Season'])]
    #[TestWith(['Hotaru no Yomeiri', 'hotaruno  yomeiri!'])]
    #[TestWith(['Pokémon', 'Pokemon'])]
    public function test_title_key_ignores_season_case_and_punctuation(string $first, string $second): void
    {
        $this->assertSame(TextNormalizer::titleKey($first), TextNormalizer::titleKey($second));
    }

    public function test_title_key_is_not_empty_for_a_name_made_of_symbols(): void
    {
        $this->assertNotSame('', TextNormalizer::titleKey('+++'));
    }

    #[TestWith(['Attack Part 2', 'Attack'])]
    #[TestWith(['Attack Final Season', 'Attack'])]
    #[TestWith(['Весілля світлячків', 'Весілля світлячка'])]
    public function test_title_key_keeps_meaningful_differences(string $first, string $second): void
    {
        $this->assertNotSame(TextNormalizer::titleKey($first), TextNormalizer::titleKey($second));
    }

    public function test_variant_key_ignores_quotes_dashes_spacing_and_final_dot(): void
    {
        $this->assertSame(
            TextNormalizer::variantKey('Група  «Терези» – так.'),
            TextNormalizer::variantKey('група "терези" - так'),
        );
        $this->assertNotSame(TextNormalizer::variantKey('Сторожова миша'), TextNormalizer::variantKey('Миша на сторожі'));
    }
}
