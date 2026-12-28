<?php

namespace App\Console\Commands\Descriptions\Concerns;

use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;

/**
 * The commands are read by an agent: one line of JSON and nothing else.
 */
trait AnswersWithJson
{
    /**
     * @param callable(): array<string, mixed> $action
     */
    private function answer(callable $action): int
    {
        try {
            $this->printJson($action());
        } catch (DescriptionException $exception) {
            $this->printJson(['error' => $exception->getMessage()]);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function findBatch(int $id): AnimeDescriptionBatch
    {
        return AnimeDescriptionBatch::query()->find($id) ?? throw new DescriptionException("Партії {$id} немає.");
    }

    private function findDescription(int $batchId, int $malId): AnimeDescription
    {
        return $this->findBatch($batchId)->descriptions()->with('anime')->whereRelation('anime', 'mal_id', $malId)->first()
            ?? throw new DescriptionException("Аніме {$malId} немає в партії {$batchId}.");
    }

    /**
     * @param array<string, mixed> $data
     */
    private function printJson(array $data): void
    {
        $this->output->writeln((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $this->output::OUTPUT_RAW);
    }
}
