<?php

namespace App\Domain\AnimeDescriptions\Actions;

use App\Domain\AnimeDescriptions\Checks\SmallFixes;
use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionStageEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Domain\AnimeDescriptions\Files\AgentAnswers;
use App\Models\AnimeDescription;

/**
 * Takes the work of the agents: marks the stage, checks the answers and saves them.
 */
class SubmitDescriptionAction
{
    public function __construct(
        private readonly AgentAnswers $answers,
        private readonly TextChecker $checker,
        private readonly SmallFixes $fixes,
    ) {}

    /**
     * The attempt did not give an answer that can be read.
     */
    public function fail(AnimeDescription $description, string $reason): void
    {
        DescriptionState::move($description, DescriptionStatusEnum::Queued, ['stage' => null, 'failure_reason' => $reason]);
    }

    /**
     * @return list<DescriptionProblem>|null problems that stop the text, null when the answer is saved
     */
    public function handle(AnimeDescription $description, ?int $draft, bool $withProblems): ?array
    {
        $this->ensureInProgress($description);
        $facts = $this->answers->facts($description);
        $saved = ['stage' => null, 'facts' => $facts['facts'], 'names' => $facts['names'], 'conflicts' => $facts['conflicts']];

        if (! $facts['enough']) {
            DescriptionState::move($description, DescriptionStatusEnum::InsufficientData, [...$saved, 'failure_reason' => $facts['missing'] ?: 'Замало фактів для опису.']);

            return null;
        }

        $draft = $this->requireDraft($draft);
        $text = $this->answers->draft($description, $draft);
        $problems = [...$this->answers->review($description, $draft, $text), ...$this->automaticProblems($description, $text, $facts['names'])];
        $blocking = array_values(array_filter($problems, static fn (DescriptionProblem $problem): bool => $problem->serious || $problem->type === ProblemTypeEnum::Length));

        if ($blocking !== [] && ! $withProblems) {
            return $blocking;
        }

        $fixed = $blocking === []
            ? $this->fixes->apply($text, $problems, fn (string $candidate): bool => $this->automaticProblems($description, $candidate, $facts['names']) === [])
            : ['text' => $text, 'problems' => $problems];
        $hash = $this->checker->hash($fixed['text']);

        DescriptionState::move($description, DescriptionStatusEnum::InReview, [
            ...$saved,
            'text' => $fixed['text'],
            'generated_text' => $text,
            'problems' => array_map(static fn (DescriptionProblem $problem): array => $problem->about($hash)->toArray(), $fixed['problems']),
            'failure_reason' => null,
        ]);

        return null;
    }

    /**
     * @return array{stage: string, text_hash?: string, problems?: list<DescriptionProblem>}
     */
    public function stage(AnimeDescription $description, DescriptionStageEnum $stage, ?int $draft): array
    {
        $this->ensureInProgress($description);
        $answer = ['stage' => $stage->value];

        if ($stage === DescriptionStageEnum::Checking) {
            $text = $this->answers->draft($description, $this->requireDraft($draft));
            $answer['text_hash'] = $this->checker->hash($text);
            $answer['problems'] = $this->automaticProblems($description, $text, $this->answers->facts($description)['names']);
        }

        // The same stage may repeat, and the date shows the person that the work goes on.
        $description->stage = $stage;
        $description->touch();

        return $answer;
    }

    /**
     * @param list<array{use: string, who: string, variants: list<string>}> $names
     *
     * @return list<DescriptionProblem>
     */
    private function automaticProblems(AnimeDescription $description, string $text, array $names): array
    {
        return $this->checker->check($text, array_map(SourceText::fromArray(...), $description->sources), $names);
    }

    private function ensureInProgress(AnimeDescription $description): void
    {
        if ($description->status !== DescriptionStatusEnum::InProgress) {
            throw new DescriptionException("Аніме зараз у стані «{$description->status->getLabel()}», а не «У роботі».");
        }
    }

    private function requireDraft(?int $draft): int
    {
        return $draft ?? throw new DescriptionException('Вкажіть номер чернетки: --draft=1.');
    }
}
