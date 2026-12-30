<?php

namespace Tests\Unit\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Checks\SmallFixes;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class SmallFixesTest extends TestCase
{
    private const TEXT = 'Кіт хоче їсти. Пес хоче спати.';

    public function test_a_fix_that_the_checks_refuse_stays_advice(): void
    {
        $result = (new SmallFixes())->apply(self::TEXT, [
            $this->problem('Кіт', 'Заборонений кіт'),
            $this->problem('спати', 'дрімати'),
        ], static fn (string $text): bool => ! str_contains($text, 'Заборонений'));

        $this->assertSame('Кіт хоче їсти. Пес хоче дрімати.', $result['text']);
        $this->assertSame([false, true], array_column($result['problems'], 'applied'));
    }

    #[TestWith(['хоче'])]
    #[TestWith(['миша'])]
    #[TestWith([''])]
    public function test_a_quote_that_is_not_found_exactly_once_changes_nothing(string $quote): void
    {
        $this->assertNotApplied($this->problem($quote, 'прагне'));
    }

    public function test_light_language_and_unsupported_problems_are_fixed(): void
    {
        $result = $this->apply($this->problem('Кіт', 'Котик'), $this->problem('Пес хоче', 'Пес збирається', ProblemTypeEnum::Unsupported));

        $this->assertSame('Котик хоче їсти. Пес збирається спати.', $result['text']);
        $this->assertSame([true, true], array_column($result['problems'], 'applied'));
        $this->assertSame('Кіт', $result['problems'][0]->quote);
    }

    public function test_of_two_fixes_in_one_place_only_the_first_is_made(): void
    {
        $result = $this->apply($this->problem('Кіт хоче їсти', 'Кіт голодний'), $this->problem('хоче їсти', 'прагне поїсти'));

        $this->assertSame('Кіт голодний. Пес хоче спати.', $result['text']);
        $this->assertSame([true, false], array_column($result['problems'], 'applied'));
    }

    #[TestWith([ProblemTypeEnum::Copied, false, 'Котик'])]
    #[TestWith([ProblemTypeEnum::Language, true, 'Котик'])]
    #[TestWith([ProblemTypeEnum::Language, false, null])]
    #[TestWith([ProblemTypeEnum::Language, false, ' '])]
    #[TestWith([ProblemTypeEnum::Language, false, 'Кіт'])]
    public function test_only_light_problems_with_a_new_wording_are_fixed(ProblemTypeEnum $type, bool $serious, ?string $replacement): void
    {
        $this->assertNotApplied($this->problem('Кіт', $replacement, $type, $serious));
    }

    /**
     * @return array{text: string, problems: list<DescriptionProblem>}
     */
    private function apply(DescriptionProblem ...$problems): array
    {
        return (new SmallFixes())->apply(self::TEXT, array_values($problems), static fn (string $text): bool => true);
    }

    private function assertNotApplied(DescriptionProblem $problem): void
    {
        $result = $this->apply($problem);

        $this->assertSame(self::TEXT, $result['text']);
        $this->assertEquals([$problem], $result['problems']);
    }

    private function problem(string $quote, ?string $replacement, ProblemTypeEnum $type = ProblemTypeEnum::Language, bool $serious = false): DescriptionProblem
    {
        return new DescriptionProblem($type, $serious, $quote, 'Коментар', 'Порада', ProblemOriginEnum::Agent, 'хеш', $replacement);
    }
}
