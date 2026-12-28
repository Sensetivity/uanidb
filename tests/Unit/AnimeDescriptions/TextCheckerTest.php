<?php

namespace Tests\Unit\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Checks\CopiedPhraseFinder;
use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionSourceEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class TextCheckerTest extends TestCase
{
    private const PHRASE = 'старий кіт спить удень завжди';

    public function test_a_copied_phrase_is_a_serious_problem_of_this_text(): void
    {
        $text = $this->textWithPhrase();

        $problems = $this->checker()->check($text, [$this->source('uk')], []);

        $this->assertCount(1, $problems);
        $this->assertSame(ProblemTypeEnum::Copied, $problems[0]->type);
        $this->assertTrue($problems[0]->serious);
        $this->assertSame(self::PHRASE, $problems[0]->quote);
        $this->assertSame(ProblemOriginEnum::Automatic, $problems[0]->origin);
        $this->assertSame($this->checker()->hash($text), $problems[0]->textHash);
        $this->assertEquals($problems[0], DescriptionProblem::fromArray($problems[0]->toArray()));
    }

    #[TestWith([199, true])]
    #[TestWith([200, false])]
    #[TestWith([800, false])]
    #[TestWith([801, true])]
    public function test_length_is_a_light_problem_outside_200_to_800(int $length, bool $expected): void
    {
        $problems = $this->checker()->check(str_repeat('ї', $length), [], []);

        $this->assertSame($expected ? [ProblemTypeEnum::Length] : [], array_column($problems, 'type'));
        $this->assertNotContains(true, array_column($problems, 'serious'));
    }

    public function test_name_variants_break_a_phrase(): void
    {
        $names = [['use' => 'Мурко', 'who' => 'кіт, він', 'variants' => ['Кіт']]];
        $source = new SourceText(DescriptionSourceEnum::Ukrainian, 'uk', 'Гуртом', null, 'старий кіт спить удень завжди');

        $this->assertSame([], $this->checker()->check($this->textWithPhrase(), [$source], $names));
    }

    public function test_only_ukrainian_sources_are_compared(): void
    {
        $this->assertSame([], $this->checker()->check($this->textWithPhrase(), [$this->source('en')], []));
    }

    public function test_the_hash_ignores_line_endings_and_outer_spaces(): void
    {
        $this->assertSame($this->checker()->hash("Один\nдва"), $this->checker()->hash(" Один\r\nдва\n"));
        $this->assertNotSame($this->checker()->hash('Один'), $this->checker()->hash('Два'));
    }

    private function checker(): TextChecker
    {
        return new TextChecker(new CopiedPhraseFinder());
    }

    private function source(string $language): SourceText
    {
        return new SourceText(DescriptionSourceEnum::Ukrainian, $language, 'Гуртом', null, 'Тут ' . self::PHRASE . '.');
    }

    private function textWithPhrase(): string
    {
        return 'Ось ' . self::PHRASE . '. ' . str_repeat('ї', 250);
    }
}
