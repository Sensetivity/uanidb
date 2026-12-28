<?php

namespace App\Console\Commands\Descriptions;

use App\Console\Commands\Descriptions\Concerns\AnswersWithJson;
use App\Domain\AnimeDescriptions\Actions\SubmitDescriptionAction;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\DescriptionStageEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use Illuminate\Console\Command;

class StageDescriptionCommand extends Command
{
    use AnswersWithJson;

    protected $description = 'Show in the admin panel what the agent is doing now';
    protected $signature = 'descriptions:stage
        {batch : Batch number}
        {malId : MAL ID of the anime}
        {stage : facts, writing or checking}
        {--draft= : Number of the draft to check}';

    public function handle(SubmitDescriptionAction $submit): int
    {
        return $this->answer(function () use ($submit): array {
            $stage = DescriptionStageEnum::tryFrom((string) $this->argument('stage'))
                ?? throw new DescriptionException('Етап має бути facts, writing або checking.');
            $description = $this->findDescription((int) $this->argument('batch'), (int) $this->argument('malId'));
            $answer = $submit->stage($description, $stage, $this->option('draft') === null ? null : (int) $this->option('draft'));

            if (isset($answer['problems'])) {
                $answer['problems'] = array_map(static fn (DescriptionProblem $problem): array => $problem->toArray(), $answer['problems']);
            }

            return $answer;
        });
    }
}
