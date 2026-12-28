<?php

namespace App\Domain\UkrainianData;

use App\Domain\UkrainianData\Contracts\SourceProvider;
use App\Domain\UkrainianData\Dto\AnimeEntry;
use App\Domain\UkrainianData\Dto\FetchResult;
use App\Domain\UkrainianData\Dto\PageRef;
use App\Domain\UkrainianData\Dto\RawPage;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\DataWarningLevelEnum;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Providers\AniTubeProvider;
use App\Domain\UkrainianData\Providers\GlassMoonProvider;
use App\Domain\UkrainianData\Providers\TolokaProvider;
use App\Domain\UkrainianData\Support\TextNormalizer;
use Closure;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * Collects pages of Ukrainian sites and combines them into JSON files.
 */
class UkrainianDataService
{
    private const int MAX_CONSECUTIVE_FAILURES = 5;

    public function __construct(
        private readonly TolokaProvider $toloka,
        private readonly GlassMoonProvider $glassMoon,
        private readonly AniTubeProvider $aniTube,
        private readonly RecordStore $store,
        private readonly RecordMerger $merger,
        private readonly DatabaseMatcher $matcher,
    ) {}

    /**
     * Combine the collected records without contacting the sites.
     *
     * @param list<FetchResult> $results Results to add to the report
     *
     * @return array<string, mixed> The report
     */
    public function build(array $results = [], bool $reparse = false): array
    {
        // Sources may be collected in parallel, and each run ends with a build.
        return Cache::lock('uk-data:build', 600)->block(610, function () use ($results, $reparse): array {
            $parseErrors = $reparse ? $this->reparse() : [];
            $overrides = $this->store->overrides();
            $counts = array_fill_keys(array_column(UkDataSourceEnum::cases(), 'value'), 0);
            $records = [];

            foreach ($this->store->records() as $record) {
                $records[$record->id] = $record;
                $counts[$record->source->value]++;
            }

            $entries = $this->matcher->match($this->merger->merge($records, $overrides));
            $this->store->replaceAnime($entries);

            $fetch = $this->store->report()['fetch'] ?? [];

            foreach ($results as $result) {
                $fetch[$result->source->value] = $result->toArray();
            }

            $report = $this->report($entries, $counts, $fetch, $parseErrors, array_keys(array_diff_key($overrides, $records)));
            $this->store->putReport($report);

            return $report;
        });
    }

    /**
     * @param list<string> $ids
     * @param Closure(SourceRecord): void|null $onDownload
     */
    public function fetch(UkDataSourceEnum $source, ?string $query = null, array $ids = [], ?int $limit = null, bool $refresh = false, ?Closure $onDownload = null): FetchResult
    {
        $result = new FetchResult($source);
        $provider = $this->provider($source);
        $failures = 0;

        try {
            $references = match (true) {
                $ids !== [] => $this->references($provider, $ids),
                $query !== null => $provider->search($query),
                default => $provider->pages(),
            };

            if ($references === null) {
                return $this->searchCollected($result, (string) $query);
            }

            foreach ($references as $reference) {
                if ($reference instanceof SourceRequestException) {
                    $result->errors[] = ['id' => null, 'message' => $reference->getMessage()];

                    continue;
                }

                if ($limit !== null && $result->downloaded + count($result->errors) >= $limit) {
                    break;
                }

                $result->found[] = $reference->id;
                $saved = $this->store->page($reference->id);
                $isCurrent = $saved && ! $refresh && ($reference->version === null || $reference->version === $saved->version);

                // A page saved without its record means that the previous run was interrupted.
                if ($isCurrent && $this->store->record($reference->id)?->fetchedAt === $saved->fetchedAt) {
                    $result->unchanged++;

                    continue;
                }

                try {
                    $page = $isCurrent ? $saved : $provider->download($this->withSavedListing($reference, $saved));
                    $failures = 0;
                } catch (SourceRequestException $exception) {
                    $result->errors[] = ['id' => $reference->id, 'message' => $exception->getMessage()];

                    // A page that is closed to guests says nothing about the state of the site.
                    $failures += $exception->status === 403 ? 0 : 1;

                    if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $result->stopped = "Stopped after {$failures} failures in a row";

                        break;
                    }

                    continue;
                }

                $this->store->putPage($page);

                try {
                    $record = $this->saveRecord($provider, $page);
                    $result->downloaded++;
                    $onDownload?->__invoke($record);
                } catch (Throwable $exception) {
                    $result->errors[] = ['id' => $page->id, 'message' => "Cannot parse the page: {$exception->getMessage()}"];
                }
            }
        } catch (SourceBlockedException|SourceRequestException $exception) {
            $result->stopped = $exception->getMessage();
        }

        return $result;
    }

    public function record(string $id): ?SourceRecord
    {
        return $this->store->record($id);
    }

    /**
     * Check a page number or address before any request and name its source.
     */
    public function sourceOf(string $id, ?UkDataSourceEnum $expected): UkDataSourceEnum
    {
        $source = match (true) {
            preg_match('#^(?:toloka-\d+$|https?://toloka\.to/t\d+)#', $id) === 1 => UkDataSourceEnum::Toloka,
            preg_match('#^(?:glassmoon-\d+$|https?://gwean-maslinka\.kiev\.ua/[\w-]+/?$)#', $id) === 1 => UkDataSourceEnum::GlassMoon,
            preg_match(AniTubeProvider::PAGE_URL, $id) === 1 => UkDataSourceEnum::AniTube,
            $this->savedAniTubePage($id) !== null => UkDataSourceEnum::AniTube,
            preg_match('/^\d+$/', $id) === 1 && in_array($expected, [UkDataSourceEnum::Toloka, UkDataSourceEnum::GlassMoon], true) => $expected,
            default => throw new InvalidArgumentException("Unknown page: {$id}. New AniTube pages need a full address."),
        };

        if ($expected !== null && $expected !== $source) {
            throw new InvalidArgumentException("{$id} does not belong to {$expected->value}");
        }

        return $source;
    }

    private function provider(UkDataSourceEnum $source): SourceProvider
    {
        return match ($source) {
            UkDataSourceEnum::Toloka => $this->toloka,
            UkDataSourceEnum::GlassMoon => $this->glassMoon,
            UkDataSourceEnum::AniTube => $this->aniTube,
        };
    }

    /**
     * @param list<string> $ids
     *
     * @return iterable<PageRef|SourceRequestException>
     */
    private function references(SourceProvider $provider, array $ids): iterable
    {
        foreach ($ids as $id) {
            try {
                yield $provider->reference($this->savedAniTubePage($id)->url ?? $id);
            } catch (SourceRequestException $exception) {
                yield $exception;
            }
        }
    }

    /**
     * @return list<array{id: string, message: string}>
     */
    private function reparse(): array
    {
        $errors = [];

        foreach ($this->store->pages() as $page) {
            try {
                $this->saveRecord($this->provider($page->source), $page);
            } catch (Throwable $exception) {
                $errors[] = ['id' => $page->id, 'message' => $exception->getMessage()];
            }
        }

        return $errors;
    }

    /**
     * @param list<AnimeEntry> $entries
     * @param array<string, int> $counts
     * @param array<string, array<string, mixed>> $fetch
     * @param list<array{id: string, message: string}> $parseErrors
     * @param list<string> $unknownOverrides
     *
     * @return array<string, mixed>
     */
    private function report(array $entries, array $counts, array $fetch, array $parseErrors, array $unknownOverrides): array
    {
        $review = [];
        $possible = [];

        foreach ($entries as $entry) {
            foreach ($entry->warnings as $warning) {
                if ($warning->level === DataWarningLevelEnum::Review) {
                    $review[] = ['key' => $entry->key, 'records' => array_column($entry->releases, 'record'), 'code' => $warning->code, 'message' => $warning->message];
                }
            }

            if ($entry->possibleMatches !== []) {
                $possible[] = ['key' => $entry->key, 'titles_original' => $entry->titlesOriginal, 'matches' => $entry->possibleMatches];
            }
        }

        $count = static fn (Closure $condition): int => count(array_filter($entries, $condition));

        return [
            'generated_at' => now()->toIso8601String(),
            'records' => $counts,
            'anime' => count($entries),
            'with_mal_id' => $count(static fn (AnimeEntry $entry): bool => $entry->malId !== null),
            'with_description' => $count(static fn (AnimeEntry $entry): bool => $entry->descriptionsUk !== []),
            'with_episode_titles' => $count(static fn (AnimeEntry $entry): bool => $entry->episodes !== []),
            'with_ukrainian_dub' => $count(static fn (AnimeEntry $entry): bool => $entry->hasUkrainianDub === true),
            'with_ukrainian_subtitles' => $count(static fn (AnimeEntry $entry): bool => $entry->hasUkrainianSubtitles === true),
            'fetch' => $fetch,
            'parse_errors' => $parseErrors,
            'unknown_overrides' => $unknownOverrides,
            'review' => $review,
            'possible_matches' => $possible,
        ];
    }

    /**
     * AniTube pages open only by a full address, which is known for the saved ones.
     */
    private function savedAniTubePage(string $id): ?RawPage
    {
        return preg_match('/^anitube-\d+$/', $id) === 1 ? $this->store->page($id) : null;
    }

    private function saveRecord(SourceProvider $provider, RawPage $page): SourceRecord
    {
        $record = $provider->parse($page);
        $this->store->putRecord($record);

        return $record;
    }

    private function searchCollected(FetchResult $result, string $query): FetchResult
    {
        $key = TextNormalizer::titleKey($query);
        $isEmpty = true;

        foreach ($this->store->records($result->source) as $record) {
            $isEmpty = false;

            if (array_any([...$record->titlesUk, ...$record->titlesOriginal], static fn (string $title): bool => str_contains(TextNormalizer::titleKey($title), $key))) {
                $result->found[] = $record->id;
            }
        }

        if ($isEmpty) {
            $result->notice = 'Its site search may not be used by robots. Collect AniTube first: php artisan uk-data:fetch anitube';
        }

        return $result;
    }

    /**
     * A page opened by its address has no listing card, so the card saved earlier is kept.
     */
    private function withSavedListing(PageRef $reference, ?RawPage $saved): PageRef
    {
        return new PageRef(
            $reference->id,
            $reference->source,
            $reference->url,
            $reference->section ?? $saved?->section,
            $reference->version ?? $saved?->version,
            $reference->listingHtml ?? $saved?->listingHtml,
            $reference->html,
        );
    }
}
