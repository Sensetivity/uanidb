<?php

namespace App\Domain\UkrainianData\AnimeNewsNetwork;

use App\Domain\UkrainianData\Enums\FactSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\RecordStore;
use App\Domain\UkrainianData\Support\SourceHttpClient;
use App\Domain\UkrainianData\Support\WikidataClient;

/**
 * Saves encyclopedia entries of Anime News Network, one file per anime.
 *
 * Its terms require naming the source and linking to the entry wherever the data is shown.
 */
class AnnService
{
    private const string API_URL = 'https://cdn.animenewsnetwork.com/encyclopedia/api.xml';
    private const string ATTRIBUTION = 'Anime News Network';
    private const int BATCH = 50;
    private const string PAGE_URL = 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=';

    public function __construct(
        private readonly SourceHttpClient $client,
        private readonly WikidataClient $wikidata,
        private readonly AnnEntryParser $parser,
        private readonly RecordStore $store,
    ) {}

    /**
     * @param array<int, string> $titles Titles of all anime in the database by MAL ID
     * @param list<int> $only Collect only these MAL IDs
     *
     * @return array{saved: int, downloaded: int, errors: list<string>, stopped: string|null}
     */
    public function fetch(array $titles, array $only = [], bool $refresh = false): array
    {
        $result = ['saved' => 0, 'downloaded' => 0, 'errors' => [], 'stopped' => null];

        try {
            $links = $this->links(array_keys($titles));
        } catch (SourceBlockedException|SourceRequestException $exception) {
            return [...$result, 'stopped' => $exception->getMessage()];
        }

        $chosen = $only === [] ? $links : array_intersect_key($links, array_flip($only));
        $entries = $refresh ? [] : $this->savedEntries();
        $missing = array_values(array_diff(array_unique(array_merge(...array_values($chosen))), array_keys($entries)));

        foreach (array_chunk($missing, self::BATCH) as $ids) {
            try {
                $received = $this->download($ids);
            } catch (SourceRequestException $exception) {
                $result['errors'][] = $exception->getMessage() . ' (entries ' . implode(', ', $ids) . ')';

                continue;
            } catch (SourceBlockedException $exception) {
                $result['stopped'] = $exception->getMessage();

                break;
            }

            $entries += $received;
            $result['downloaded'] += count($received);

            foreach (array_diff($ids, array_keys($received)) as $id) {
                $result['errors'][] = "Anime News Network has no entry {$id}";
            }
        }

        $users = [];

        foreach ($links as $malId => $ids) {
            foreach ($ids as $id) {
                $users[$id][] = $malId;
            }
        }

        foreach ($chosen as $malId => $ids) {
            $found = [];

            foreach ($ids as $id) {
                if (isset($entries[$id])) {
                    $found[] = ['ann_id' => $id, 'url' => self::PAGE_URL . $id, 'attribution' => self::ATTRIBUTION, 'also_used_for' => array_values(array_diff($users[$id], [$malId])), ...$entries[$id]];
                }
            }

            if ($found !== []) {
                $this->store->putAnn($malId, ['mal_id' => $malId, 'title' => $titles[$malId], 'entries' => $found]);
                $result['saved']++;
            }
        }

        return $result;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function download(array $ids): array
    {
        $fetchedAt = now()->toIso8601String();
        $entries = $this->parser->parse($this->client->get(FactSourceEnum::AnimeNewsNetwork, self::API_URL . '?anime=' . implode('/', $ids)));

        return array_map(static fn (array $entry): array => ['fetched_at' => $fetchedAt, ...$entry], $entries);
    }

    /**
     * Wikidata knows both identifiers, so titles are never guessed.
     *
     * @param list<int> $malIds
     *
     * @return array<int, list<int>> ANN identifiers by MAL ID
     */
    private function links(array $malIds): array
    {
        if ($malIds === []) {
            return [];
        }

        $ids = WikidataClient::values($malIds);
        $links = [];

        foreach ($this->wikidata->query("SELECT DISTINCT ?mal ?ann WHERE { VALUES ?mal { {$ids} } ?item wdt:P4086 ?mal ; wdt:P1985 ?ann }") as $row) {
            $links[(int) $row['mal']['value']][] = (int) $row['ann']['value'];
        }

        ksort($links);

        return array_map(static function (array $ids): array {
            sort($ids);

            return $ids;
        }, $links);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function savedEntries(): array
    {
        $entries = [];

        foreach ($this->store->ann() as $file) {
            foreach ($file['entries'] as $entry) {
                $entries[$entry['ann_id']] = array_diff_key($entry, array_flip(['ann_id', 'url', 'attribution', 'also_used_for']));
            }
        }

        return $entries;
    }
}
