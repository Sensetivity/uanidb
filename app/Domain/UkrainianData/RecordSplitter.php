<?php

namespace App\Domain\UkrainianData;

use App\Domain\UkrainianData\Dto\EpisodeTitle;
use App\Domain\UkrainianData\Dto\RecordPart;
use App\Domain\UkrainianData\Dto\RecordWarning;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\DataWarningLevelEnum;
use App\Domain\UkrainianData\Support\TextNormalizer;
use RuntimeException;
use Throwable;

/**
 * Applies the manual override of a record and divides the record into seasons.
 */
class RecordSplitter
{
    private const array FIXED_FIELDS = ['schema_version', 'id', 'source', 'url', 'section', 'fetched_at', 'record_hash'];
    private const array OVERRIDE_KEYS = ['record_hash', 'fields', 'same_as', 'not_same_as', 'parts', 'note'];

    /**
     * @param array<string, mixed>|null $override
     *
     * @return list<RecordPart>
     */
    public function split(SourceRecord $record, ?array $override): array
    {
        if ($override === null) {
            return $this->seasons($record, [], []);
        }

        try {
            $corrected = $this->correct($record, $override);
            $sameAs = array_values(array_map(strval(...), $override['same_as'] ?? []));
            $notSameAs = array_values(array_map(strval(...), $override['not_same_as'] ?? []));

            return empty($override['parts'])
                ? $this->seasons($corrected, $sameAs, $notSameAs)
                : array_map(fn (array $part): RecordPart => $this->manualPart($corrected, $part, $sameAs, $notSameAs), array_values($override['parts']));
        } catch (Throwable $exception) {
            throw new RuntimeException("Invalid override {$record->id}: {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @param array<string, mixed> $override
     */
    private function correct(SourceRecord $record, array $override): SourceRecord
    {
        $data = $record->toArray();
        $fields = $override['fields'] ?? [];
        $unknown = [...array_diff_key($override, array_flip(self::OVERRIDE_KEYS)), ...array_diff_key($fields, array_diff_key($data, array_flip(self::FIXED_FIELDS)))];

        if ($unknown !== []) {
            throw new RuntimeException('unknown fields ' . implode(', ', array_keys($unknown)));
        }

        $data = [...$data, ...$fields];

        if (($override['record_hash'] ?? null) !== $record->hash()) {
            $data['warnings'][] = new RecordWarning('override_outdated', DataWarningLevelEnum::Review, 'Сторінка змінилася після ручного виправлення')->toArray();
        }

        return SourceRecord::fromArray($data);
    }

    /**
     * @param list<string> $titles
     *
     * @return list<string>
     */
    private function keys(array $titles): array
    {
        return array_values(array_unique(array_map(TextNormalizer::titleKey(...), $titles)));
    }

    /**
     * @param array<string, mixed> $part
     * @param list<string> $sameAs
     * @param list<string> $notSameAs
     */
    private function manualPart(SourceRecord $record, array $part, array $sameAs, array $notSameAs): RecordPart
    {
        if (($unknown = array_diff(array_keys($part), ['mal_id', 'season', 'episodes'])) !== []) {
            throw new RuntimeException('unknown part fields ' . implode(', ', $unknown));
        }

        [$from, $to] = $part['episodes'] ?? throw new RuntimeException('a part needs "episodes": [from, to]');
        $seasons = $this->recordSeasons($record);
        $season = $part['season'] ?? null;

        if ($season === null && count($seasons) > 1) {
            throw new RuntimeException('a part of a page with several seasons needs "season"');
        }

        return new RecordPart(
            record: $record,
            season: $season ?? $seasons[0] ?? 1,
            seasonAssumed: $season === null && $seasons === [],
            isShared: true,
            malId: $part['mal_id'] ?? throw new RuntimeException('a part needs "mal_id"'),
            anidbId: null,
            titleKeys: $this->keys($record->titlesOriginal),
            ukrainianKeys: $this->keys($record->titlesUk),
            episodes: array_values(array_filter($record->episodes, static fn (EpisodeTitle $episode): bool => $episode->number >= $from && $episode->number <= $to
                && (count($seasons) < 2 || $episode->season === null || $episode->season === $season))),
            episodesTotal: $to - $from + 1,
            sameAs: $sameAs,
            notSameAs: $notSameAs,
        );
    }

    /**
     * @return list<int>
     */
    private function recordSeasons(SourceRecord $record): array
    {
        $listed = array_filter(array_map(static fn (EpisodeTitle $episode): ?int => $episode->season, $record->episodes), is_int(...));

        return $record->seasons ?: array_values(array_unique($listed));
    }

    /**
     * @param list<string> $sameAs
     * @param list<string> $notSameAs
     *
     * @return list<RecordPart>
     */
    private function seasons(SourceRecord $record, array $sameAs, array $notSameAs): array
    {
        $seasons = $this->recordSeasons($record);
        $isShared = count($seasons) > 1;

        return array_map(fn (int $season): RecordPart => new RecordPart(
            record: $record,
            season: $season,
            seasonAssumed: $seasons === [],
            isShared: $isShared,
            malId: $isShared ? null : $record->malId,
            anidbId: $isShared ? null : $record->anidbId,
            titleKeys: $this->keys($record->titlesOriginal),
            ukrainianKeys: $this->keys($record->titlesUk),
            episodes: array_values(array_filter(
                $record->episodes,
                static fn (EpisodeTitle $episode): bool => $episode->season === $season || ($episode->season === null && ! $isShared),
            )),
            episodesTotal: $isShared ? null : $record->episodesTotal,
            sameAs: $sameAs,
            notSameAs: $notSameAs,
        ), $seasons ?: [1]);
    }
}
