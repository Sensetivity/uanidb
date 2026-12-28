<?php

namespace App\Console\Commands\Descriptions;

use App\Console\Commands\Descriptions\Concerns\AnswersWithJson;
use App\Domain\AnimeDescriptions\Actions\SubmitDescriptionAction;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use Illuminate\Console\Command;

class SubmitDescriptionCommand extends Command
{
    use AnswersWithJson;

    protected $description = 'Check the answers of the agents and save them';
    protected $signature = 'descriptions:submit
        {batch : Batch number}
        {malId : MAL ID of the anime}
        {--draft= : Number of the draft to save}
        {--with-problems : Save the text even if it has serious problems}
        {--failed= : Why there is no answer; returns the anime to the queue}';

    public function handle(SubmitDescriptionAction $submit): int
    {
        return $this->answer(function () use ($submit): array {
            $description = $this->findDescription((int) $this->argument('batch'), (int) $this->argument('malId'));

            if (filled($this->option('failed'))) {
                $submit->fail($description, (string) $this->option('failed'));

                return ['accepted' => true, 'status' => 'queued', 'problems' => []];
            }

            $draft = $this->option('draft') === null ? null : (int) $this->option('draft');
            $blocking = $submit->handle($description, $draft, (bool) $this->option('with-problems'));

            if ($blocking !== null) {
                return [
                    'accepted' => false,
                    'problems' => array_map(static fn (DescriptionProblem $problem): array => $problem->toArray(), $blocking),
                ];
            }

            return [
                'accepted' => true,
                'status' => $description->status === DescriptionStatusEnum::InReview ? 'in_review' : 'insufficient_data',
                'problems' => $description->problems ?? [],
            ];
        });
    }
}
