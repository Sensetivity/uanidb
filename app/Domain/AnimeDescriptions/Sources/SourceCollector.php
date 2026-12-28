<?php

namespace App\Domain\AnimeDescriptions\Sources;

use App\Domain\UkrainianData\AnimeNewsNetwork\AnnService;
use App\Domain\UkrainianData\UkrainianDataService;
use App\Domain\UkrainianData\Wikipedia\WikipediaService;
use App\Models\Anime;
use Illuminate\Support\Facades\Log;

/**
 * Finds sources for newly imported anime. Pages of the Ukrainian sites are only linked here, not downloaded.
 */
class SourceCollector
{
    /** Keeps one run shorter than the timeout of its job. */
    private const int BATCH = 40;

    public function __construct(
        private readonly WikipediaService $wikipedia,
        private readonly AnnService $ann,
        private readonly UkrainianDataService $ukrainianData,
        private readonly SourceCounter $counter,
    ) {}

    /**
     * @return bool Whether more anime are waiting and the sites still answer
     */
    public function collect(): bool
    {
        /** @var list<int> $malIds */
        $malIds = Anime::query()->awaitingSources()->orderBy('id')->limit(self::BATCH)->pluck('mal_id')->all();

        if ($malIds === []) {
            return false;
        }

        /** @var array<int, string> $titles */
        $titles = Anime::query()->whereNotNull('mal_id')->orderBy('mal_id')->pluck('title', 'mal_id')->all();
        $results = [
            'wikipedia' => $this->wikipedia->fetch($titles, $malIds),
            'ann' => $this->ann->fetch($titles, $malIds),
        ];

        $this->ukrainianData->build();
        $this->counter->rebuild();
        $this->logProblems($results);

        // Anime stay in the queue after a refusal, so that the next import tries them again.
        if (array_any($results, static fn (array $result): bool => $result['stopped'] !== null)) {
            return false;
        }

        // The query builder leaves updated_at and the activity log alone: the anime itself has not changed.
        Anime::query()->whereIn('mal_id', $malIds)->toBase()->update(['sources_collected_at' => now()]);

        return Anime::query()->awaitingSources()->exists();
    }

    /**
     * @param array<string, array{saved: int, downloaded: int, errors: list<string>, stopped: string|null}> $results
     */
    private function logProblems(array $results): void
    {
        foreach ($results as $source => $result) {
            if ($result['errors'] !== [] || $result['stopped'] !== null) {
                Log::warning("Sources for descriptions: problems with {$source}.", ['errors' => $result['errors'], 'stopped' => $result['stopped']]);
            }
        }
    }
}
