<?php

namespace Tests\Unit\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\AnimeEntry;
use App\Domain\UkrainianData\Dto\AudioTrack;
use App\Domain\UkrainianData\Dto\EpisodeTitle;
use App\Domain\UkrainianData\Dto\RecordWarning;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\DubTypeEnum;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\RecordMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RecordMergerTest extends TestCase
{
    /**
     * @return array<string, array{bool|null, bool|null, bool|null}>
     */
    public static function availability(): array
    {
        return ['one yes' => [true, false, true], 'no and unknown' => [false, null, false], 'unknown' => [null, null, null]];
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, bool}>
     */
    public static function pairs(): array
    {
        $other = ['titlesOriginal' => ['Other']];

        return [
            'same MAL ID' => [['malId' => 5], ['malId' => 5, ...$other], true],
            'same AniDB ID' => [['anidbId' => 5], ['anidbId' => 5, ...$other], true],
            'link to the other record' => [['linkedRecords' => ['toloka-2']], $other, true],
            'link, but another season' => [['linkedRecords' => ['toloka-2']], [...$other, 'seasons' => [2]], false],
            'link, but another year' => [['linkedRecords' => ['toloka-2']], [...$other, 'yearFrom' => 2020, 'yearTo' => 2020], false],
            'same IMDb ID and title, unknown year' => [['imdbId' => 'tt1'], ['imdbId' => 'tt1', 'yearFrom' => null, 'yearTo' => null], true],
            'same IMDb ID, another title' => [['imdbId' => 'tt1'], ['imdbId' => 'tt1', ...$other], false],
            'same title and year' => [[], ['titlesOriginal' => ['NAME!']], true],
            'same title, season written in the title' => [['seasons' => [2]], ['titlesOriginal' => ['Name 2nd Season'], 'seasons' => [2]], true],
            'same title, another year' => [[], ['yearFrom' => 2025, 'yearTo' => 2025], false],
            'same title, another season' => [['seasons' => [1]], ['seasons' => [2]], false],
            'different MAL IDs' => [['malId' => 5], ['malId' => 6], false],
            'different MAL IDs, same AniDB ID' => [['malId' => 5, 'anidbId' => 1], ['malId' => 6, 'anidbId' => 1], false],
            'series and movie' => [['type' => AnimeTypeEnum::TV], ['type' => AnimeTypeEnum::MOVIE], false],
            'movie and a page with episodes' => [['type' => AnimeTypeEnum::MOVIE], ['episodesTotal' => 12], false],
            'series and ONA' => [['type' => AnimeTypeEnum::TV], ['type' => AnimeTypeEnum::ONA], true],
            'no original title' => [['titlesOriginal' => []], ['titlesOriginal' => []], false],
        ];
    }

    public function test_a_film_is_not_joined_with_a_series_of_unknown_length(): void
    {
        $this->assertCount(2, $this->merge([$this->record(1, type: AnimeTypeEnum::MOVIE), $this->record(2, episodesAvailable: 12)]));
        $this->assertCount(2, $this->merge([$this->record(1, type: AnimeTypeEnum::MOVIE), $this->record(2, episodes: [new EpisodeTitle(null, 1, 'А'), new EpisodeTitle(null, 2, 'Б')])]));
    }

    public function test_a_page_with_several_seasons_joins_each_of_them(): void
    {
        $entries = $this->merge([
            $this->record(1, seasons: [1], yearFrom: 2024, yearTo: 2024, episodesTotal: 25),
            $this->record(2, seasons: [2], yearFrom: 2026, yearTo: 2026),
            $this->record(3, seasons: [1, 2], yearFrom: 2024, yearTo: 2026, malId: 99, episodesTotal: 37, episodes: [
                new EpisodeTitle(1, 1, 'Альфа'), new EpisodeTitle(2, 1, 'Гамма'), new EpisodeTitle(null, 7, 'Без сезону'),
            ]),
        ]);

        $this->assertSame(['toloka-1', 'toloka-2'], array_keys($entries));
        $this->assertSame([null, null], [$entries['toloka-1']->malId, $entries['toloka-2']->malId]);
        $this->assertSame([25, null], [$entries['toloka-1']->episodesTotal, $entries['toloka-2']->episodesTotal]);
        $this->assertSame(['Альфа'], $this->episodeTitles($entries['toloka-1']));
        $this->assertSame(['Гамма'], $this->episodeTitles($entries['toloka-2']));
    }

    public function test_a_record_between_two_mal_ids_stays_separate_in_any_order(): void
    {
        $records = [$this->record(1, malId: 5), $this->record(2), $this->record(3, malId: 6)];

        foreach ([[0, 1, 2], [2, 1, 0], [1, 0, 2], [1, 2, 0]] as $order) {
            $entries = $this->merge(array_map(static fn (int $index): SourceRecord => $records[$index], $order));

            $this->assertSame(['mal-5', 'mal-6', 'toloka-2'], array_keys($entries));
            $this->assertSame(['mal-5', 'mal-6'], array_column($entries['toloka-2']->possibleMatches, 'key'));
            $this->assertContains('toloka-2', array_column($entries['mal-5']->possibleMatches, 'key'));
            $this->assertSame(['ambiguous_match'], $this->codes($entries['toloka-2']));
        }
    }

    public function test_a_remake_is_not_joined_through_a_page_with_several_seasons(): void
    {
        $entries = $this->merge([
            $this->record(1, yearFrom: 1989, yearTo: 1989),
            $this->record(2, yearFrom: 2024, yearTo: 2024),
            $this->record(3, yearFrom: 2024, yearTo: 2026, seasons: [1, 2]),
        ]);

        $this->assertSame(['toloka-1', 'toloka-2', 'toloka-3-s2'], array_keys($entries));
        $this->assertSame(['toloka-2', 'toloka-3'], array_column($entries['toloka-2']->releases, 'record'));
        $this->assertSame([], $entries['toloka-1']->possibleMatches);
    }

    public function test_a_shared_anidb_id_does_not_choose_between_two_mal_ids(): void
    {
        $entries = $this->merge([
            $this->record(1, malId: 1, anidbId: 5, titlesOriginal: ['One']),
            $this->record(2, malId: 2, anidbId: 5, titlesOriginal: ['Two']),
            $this->record(3, anidbId: 5, titlesOriginal: ['Two']),
        ]);

        $this->assertSame(['anidb-5', 'mal-1', 'mal-2'], array_keys($entries));
        $this->assertSame(['ambiguous_match'], $this->codes($entries['anidb-5']));
        $this->assertStringContainsString('mal-1 (toloka-1), mal-2 (toloka-2)', $entries['anidb-5']->warnings[0]->message);
    }

    public function test_a_similar_title_is_only_a_possible_match(): void
    {
        $entries = $this->merge([
            $this->record(1, titlesOriginal: ['Hotaru no Yomeiri']),
            $this->record(2, titlesOriginal: ['Hotaruno Yomeiri: choitashi']),
            $this->record(3, titlesOriginal: ['Something Else']),
        ]);

        $this->assertSame([['key' => 'toloka-2', 'reason' => 'similar_title']], $entries['toloka-1']->possibleMatches);
        $this->assertSame([['key' => 'toloka-1', 'reason' => 'similar_title']], $entries['toloka-2']->possibleMatches);
        $this->assertSame([], $entries['toloka-3']->possibleMatches);
    }

    public function test_an_override_may_split_a_page_between_mal_entries(): void
    {
        $record = $this->record(1, episodesTotal: 3, episodes: [new EpisodeTitle(null, 1, 'А'), new EpisodeTitle(null, 2, 'Б'), new EpisodeTitle(null, 3, 'В')]);

        $entries = $this->merge([$record], ['toloka-1' => ['record_hash' => $record->hash(), 'parts' => [
            ['mal_id' => 111, 'episodes' => [1, 2]],
            ['mal_id' => 222, 'episodes' => [3, 3]],
        ]]]);

        $this->assertSame(['mal-111', 'mal-222'], array_keys($entries));
        $this->assertSame([['А', 'Б'], ['В']], [$this->episodeTitles($entries['mal-111']), $this->episodeTitles($entries['mal-222'])]);
        $this->assertSame([2, 1], [$entries['mal-111']->episodesTotal, $entries['mal-222']->episodesTotal]);
    }

    public function test_an_override_of_a_changed_page_still_works_but_needs_a_review(): void
    {
        $entry = $this->merge([$this->record(1)], ['toloka-1' => ['record_hash' => 'old', 'fields' => ['mal_id' => 7]]])['mal-7'];

        $this->assertSame(['override_outdated'], $this->codes($entry));
        $this->assertSame('review', $entry->warnings[0]->level->value);
    }

    public function test_an_override_with_an_unknown_field_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('toloka-1');

        $this->merge([$this->record(1)], ['toloka-1' => ['record_hash' => 'x', 'fields' => ['malid' => 7]]]);
    }

    public function test_an_unknown_season_counts_as_the_first(): void
    {
        $entries = $this->merge([$this->record(1), $this->record(2, seasons: [1]), $this->record(3, titlesOriginal: ['Alone'])]);

        $this->assertSame([1, false], [$entries['toloka-1']->season, $entries['toloka-1']->seasonAssumed]);
        $this->assertSame([1, true], [$entries['toloka-3']->season, $entries['toloka-3']->seasonAssumed]);
        $this->assertSame([], $entries['toloka-3']->warnings);
    }

    #[DataProvider('availability')]
    public function test_availability_is_combined(?bool $first, ?bool $second, ?bool $expected): void
    {
        $entry = $this->merge([$this->record(1, hasUkrainianDub: $first), $this->record(2, hasUkrainianDub: $second)])['toloka-1'];

        $this->assertSame($expected, $entry->hasUkrainianDub);
        $this->assertNull($entry->hasUkrainianSubtitles);
    }

    public function test_different_episode_numbering_is_reported_but_not_changed(): void
    {
        $entry = $this->merge([
            $this->record(1, episodesTotal: 2, episodes: [new EpisodeTitle(null, 1, 'А'), new EpisodeTitle(null, 2, 'Б')]),
            $this->record(2, episodes: [new EpisodeTitle(null, 73, 'А'), new EpisodeTitle(null, 74, 'Б')]),
        ])['toloka-1'];

        $this->assertSame([1, 2, 73, 74], array_column($entry->episodes, 'number'));
        $this->assertSame(['numbering_conflict'], $this->codes($entry));
    }

    public function test_file_names_never_collide(): void
    {
        $entries = $this->merge([
            $this->record(1, imdbId: 'tt1', titlesOriginal: ['One']),
            $this->record(2, imdbId: 'tt1', titlesOriginal: ['Two']),
            $this->record(3, imdbId: 'tt3', titlesOriginal: ['Three']),
            $this->record(4, anidbId: 4, titlesOriginal: ['Four']),
        ]);

        $this->assertSame(['anidb-4', 'imdb-tt1-s1-toloka-1', 'imdb-tt1-s1-toloka-2', 'imdb-tt3-s1'], array_keys($entries));
    }

    public function test_one_mal_id_on_pages_of_different_seasons_needs_a_review(): void
    {
        $entry = $this->merge([
            $this->record(1, malId: 1, seasons: [1], yearFrom: 2020, yearTo: 2020),
            $this->record(2, malId: 1, seasons: [2], yearFrom: 2024, yearTo: 2024),
        ])['mal-1'];

        $this->assertSame(['same_id_conflict'], $this->codes($entry));
    }

    public function test_one_mal_id_on_pages_with_different_titles_needs_a_review(): void
    {
        $entry = $this->merge([
            $this->record(1, malId: 5, titlesUk: ['Назва']),
            $this->record(2, malId: 5, titlesUk: ['Назва'], titlesOriginal: ['Alternative']),
            $this->record(3, malId: 5, titlesUk: ['Назва: замальовки'], titlesOriginal: ['Name: Extra']),
        ])['mal-5'];

        $this->assertSame(['titles_differ'], $this->codes($entry));
        $this->assertStringContainsString('toloka-3', $entry->warnings[0]->message);
    }

    public function test_override_references_without_effect_are_reported(): void
    {
        $records = [$this->record(1, malId: 5), $this->record(2, malId: 6), $this->record(3, titlesOriginal: ['Other'])];
        $override = static fn (int $index, array $fields): array => ['record_hash' => $records[$index]->hash(), ...$fields];

        $entries = $this->merge($records, [
            'toloka-1' => $override(0, ['same_as' => ['toloka-2']]),
            'toloka-3' => $override(2, ['same_as' => ['mal-5'], 'not_same_as' => ['toloka-2']]),
        ]);

        $this->assertSame(['override_reference_ignored'], $this->codes($entries['mal-5']));
        $this->assertSame(['override_reference_ignored'], $this->codes($entries['toloka-3']));
        $this->assertStringContainsString('mal-5', $entries['toloka-3']->warnings[0]->message);
        $this->assertStringNotContainsString('toloka-2', $entries['toloka-3']->warnings[0]->message);
    }

    public function test_overrides_correct_fields_and_grouping(): void
    {
        $records = [$this->record(1), $this->record(2), $this->record(3, titlesOriginal: ['Other'])];

        $entries = $this->merge($records, [
            'toloka-1' => ['record_hash' => $records[0]->hash(), 'fields' => ['mal_id' => 7], 'same_as' => ['toloka-3']],
            'toloka-2' => ['record_hash' => $records[1]->hash(), 'not_same_as' => ['toloka-1']],
        ]);

        $this->assertSame(['mal-7', 'toloka-2'], array_keys($entries));
        $this->assertSame(['toloka-1', 'toloka-3'], array_column($entries['mal-7']->releases, 'record'));
        $this->assertSame([[], []], [$entries['mal-7']->possibleMatches, $entries['toloka-2']->possibleMatches]);
        $this->assertSame([], $entries['mal-7']->warnings);
    }

    public function test_parts_of_a_page_may_name_their_season(): void
    {
        $record = $this->record(1, seasons: [1, 2], episodes: [new EpisodeTitle(1, 1, 'Альфа'), new EpisodeTitle(2, 1, 'Гамма')]);
        $override = ['record_hash' => $record->hash(), 'parts' => [
            ['mal_id' => 111, 'season' => 1, 'episodes' => [1, 1]],
            ['mal_id' => 222, 'season' => 2, 'episodes' => [1, 1]],
        ]];

        $entries = $this->merge([$record, $this->record(2, seasons: [2])], ['toloka-1' => $override]);

        $this->assertSame(['mal-111', 'mal-222'], array_keys($entries));
        $this->assertSame([['Альфа'], ['Гамма']], [$this->episodeTitles($entries['mal-111']), $this->episodeTitles($entries['mal-222'])]);
        $this->assertSame([1, 2], [$entries['mal-111']->season, $entries['mal-222']->season]);
        $this->assertSame(['toloka-1', 'toloka-2'], array_column($entries['mal-222']->releases, 'record'));

        unset($override['parts'][0]['season']);
        $this->expectExceptionMessage('season');
        $this->merge([$record], ['toloka-1' => $override]);
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     */
    #[DataProvider('pairs')]
    public function test_records_of_one_anime_are_joined(array $first, array $second, bool $joined): void
    {
        $this->assertCount($joined ? 1 : 2, $this->merge([$this->record(1, ...$first), $this->record(2, ...$second)]));
    }

    public function test_same_as_cannot_join_different_mal_ids(): void
    {
        $records = [$this->record(1, malId: 5), $this->record(2, malId: 6)];

        $this->assertCount(2, $this->merge($records, ['toloka-1' => ['record_hash' => $records[0]->hash(), 'same_as' => ['toloka-2']]]));
    }

    public function test_seasons_named_only_in_the_episode_list_are_split(): void
    {
        $entries = $this->merge([$this->record(1, episodes: [new EpisodeTitle(1, 1, 'Альфа'), new EpisodeTitle(2, 1, 'Гамма')])]);

        $this->assertSame(['toloka-1-s1', 'toloka-1-s2'], array_keys($entries));
        $this->assertSame(['Гамма'], $this->episodeTitles($entries['toloka-1-s2']));
    }

    public function test_teams_are_listed_once_with_the_largest_episode_count(): void
    {
        $entry = $this->merge([
            $this->record(1, audio: [new AudioTrack('uk', team: 'Glass Moon'), new AudioTrack('ja', DubTypeEnum::Original, team: 'Japanese')]),
            $this->record(2, audio: [new AudioTrack('uk', team: 'glass moon', episodesCount: 6), new AudioTrack('uk', team: null)]),
        ])['toloka-1'];

        $this->assertSame([['name' => 'Glass Moon', 'episodes_count' => 6, 'sources' => ['toloka-1', 'toloka-2']]], $entry->dubTeams);
    }

    public function test_translation_variants_keep_their_sources(): void
    {
        $entry = $this->merge([
            $this->record(3, titlesUk: ['Друга назва'], description: 'Опис «один» – перший.', episodes: [new EpisodeTitle(1, 1, 'Біль'), new EpisodeTitle(1, 2, 'Сторожова миша')]),
            $this->record(1, titlesUk: ['Перша назва'], description: 'Опис "один" - перший', episodes: [new EpisodeTitle(null, 1, 'біль.')]),
            $this->record(10, titlesUk: ['друга назва'], description: 'Інший опис', episodes: [new EpisodeTitle(null, 2, 'Миша на сторожі')]),
        ])['toloka-1'];

        $this->assertSame([
            ['text' => 'Друга назва', 'sources' => ['toloka-3', 'toloka-10']],
            ['text' => 'Перша назва', 'sources' => ['toloka-1']],
        ], $entry->titlesUk);
        $this->assertSame([
            ['text' => 'Опис "один" - перший', 'sources' => ['toloka-1', 'toloka-3']],
            ['text' => 'Інший опис', 'sources' => ['toloka-10']],
        ], $entry->descriptionsUk);
        $this->assertSame([
            ['number' => 1, 'titles_uk' => [['text' => 'біль.', 'sources' => ['toloka-1', 'toloka-3']]]],
            ['number' => 2, 'titles_uk' => [['text' => 'Сторожова миша', 'sources' => ['toloka-3']], ['text' => 'Миша на сторожі', 'sources' => ['toloka-10']]]],
        ], $entry->episodes);
    }

    /**
     * @return list<string>
     */
    private function codes(AnimeEntry $entry): array
    {
        return array_map(static fn (RecordWarning $warning): string => $warning->code, $entry->warnings);
    }

    /**
     * @return list<string>
     */
    private function episodeTitles(AnimeEntry $entry): array
    {
        return array_map(static fn (array $episode): string => $episode['titles_uk'][0]['text'], $entry->episodes);
    }

    /**
     * @param list<SourceRecord> $records
     * @param array<string, array<string, mixed>> $overrides
     *
     * @return array<string, AnimeEntry>
     */
    private function merge(array $records, array $overrides = []): array
    {
        $entries = new RecordMerger()->merge($records, $overrides);
        $entries = array_combine(array_map(static fn (AnimeEntry $entry): string => $entry->key, $entries), $entries);
        ksort($entries, SORT_NATURAL);

        return $entries;
    }

    private function record(int $number, mixed ...$fields): SourceRecord
    {
        return new SourceRecord(...[
            'id' => "toloka-{$number}",
            'source' => UkDataSourceEnum::Toloka,
            'url' => "https://toloka.to/t{$number}",
            'section' => 'f127',
            'fetchedAt' => '2026-12-28T00:00:00+00:00',
            'titlesOriginal' => ['Name'],
            'yearFrom' => 2026,
            'yearTo' => 2026,
            ...$fields,
        ]);
    }
}
