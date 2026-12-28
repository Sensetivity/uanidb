<?php

namespace App\Domain\AnimeDescriptions\Checks;

use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;

/**
 * Checks that do not need a model.
 */
class TextChecker
{
    public const MAX_LENGTH = 800;
    public const MIN_LENGTH = 200;

    public function __construct(private readonly CopiedPhraseFinder $phrases) {}

    /**
     * @param list<SourceText> $sources
     * @param list<array{use: string, who: string, variants: list<string>}> $names
     *
     * @return list<DescriptionProblem>
     */
    public function check(string $text, array $sources, array $names): array
    {
        $problems = [];
        $length = mb_strlen(trim($text));

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            $problems[] = $this->problem($text, ProblemTypeEnum::Length, false, '', "У тексті {$length} знаків.", 'Потрібно від ' . self::MIN_LENGTH . ' до ' . self::MAX_LENGTH . ' знаків.');
        }

        $ukrainian = array_values(array_filter($sources, static fn (SourceText $source): bool => $source->language === 'uk'));
        $phrase = $this->phrases->find(
            $text,
            array_column($ukrainian, 'text'),
            array_merge(...array_map(static fn (array $name): array => [$name['use'], ...$name['variants']], $names)),
        );

        if ($phrase !== null) {
            $problems[] = $this->problem($text, ProblemTypeEnum::Copied, true, $phrase, 'Понад чотири слова поспіль збігаються з українським джерелом.', 'Скажіть це іншими словами.');
        }

        return $problems;
    }

    public function hash(string $text): string
    {
        return hash('sha256', trim(str_replace("\r\n", "\n", $text)));
    }

    private function problem(string $text, ProblemTypeEnum $type, bool $serious, string $quote, string $comment, string $fix): DescriptionProblem
    {
        return new DescriptionProblem($type, $serious, $quote, $comment, $fix, ProblemOriginEnum::Automatic, $this->hash($text));
    }
}
