<?php

namespace App\Domain\AnimeDescriptions\Checks;

use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;

/**
 * Makes the light corrections for which the reviewer gave an exact wording, so that the writer is not called again.
 */
class SmallFixes
{
    /**
     * A correction that cannot be made for certain stays advice for the person.
     *
     * @param list<DescriptionProblem> $problems
     * @param callable(string): bool $isAllowed whether the text may look like this
     *
     * @return array{text: string, problems: list<DescriptionProblem>}
     */
    public function apply(string $text, array $problems, callable $isAllowed): array
    {
        foreach ($problems as $index => $problem) {
            $fixed = $this->fix($text, $problem);

            if ($fixed !== null && $isAllowed($fixed)) {
                $text = $fixed;
                $problems[$index] = $problem->applied();
            }
        }

        return ['text' => $text, 'problems' => $problems];
    }

    private function fix(string $text, DescriptionProblem $problem): ?string
    {
        $isLight = ! $problem->serious && in_array($problem->type, [ProblemTypeEnum::Language, ProblemTypeEnum::Unsupported], true);

        if (! $isLight || blank($problem->replacement) || $problem->replacement === $problem->quote) {
            return null;
        }

        // With several matches it is unknown which one the reviewer meant.
        return $problem->quote !== '' && substr_count($text, $problem->quote) === 1
            ? str_replace($problem->quote, (string) $problem->replacement, $text)
            : null;
    }
}
