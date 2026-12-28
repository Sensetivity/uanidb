<?php

namespace App\Console\Commands\Descriptions;

use App\Console\Commands\Descriptions\Concerns\AnswersWithJson;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Franchise\FranchiseFinder;
use App\Models\AnimeDescription;
use Illuminate\Console\Command;

class PrepareDescriptionsCommand extends Command
{
    use AnswersWithJson;

    protected $description = 'List the anime of a batch that wait for the agent';
    protected $signature = 'descriptions:prepare {batch : Batch number}';

    public function handle(FranchiseFinder $franchise): int
    {
        return $this->answer(function () use ($franchise): array {
            $batch = $this->findBatch((int) $this->argument('batch'));
            $waiting = $batch->descriptions()
                ->with('anime')
                ->whereIn('status', [DescriptionStatusEnum::Queued, DescriptionStatusEnum::Returned, DescriptionStatusEnum::InProgress])
                ->get();

            return ['batch' => $batch->id, 'items' => $franchise->order($waiting)->map(static fn (AnimeDescription $item): array => [
                'mal_id' => $item->anime->mal_id,
                'title' => $item->anime->title,
                'status' => strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $item->status->name)),
                'needs_facts' => $item->facts === null,
            ])->all()];
        });
    }
}
