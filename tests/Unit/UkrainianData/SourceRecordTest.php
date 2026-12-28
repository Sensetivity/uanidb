<?php

namespace Tests\Unit\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\AudioTrack;
use App\Domain\UkrainianData\Dto\EpisodeTitle;
use App\Domain\UkrainianData\Dto\RecordWarning;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Dto\SubtitleTrack;
use App\Domain\UkrainianData\Enums\DataWarningLevelEnum;
use App\Domain\UkrainianData\Enums\DubTypeEnum;
use App\Domain\UkrainianData\Enums\SubtitleKindEnum;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use PHPUnit\Framework\TestCase;

class SourceRecordTest extends TestCase
{
    private const FIELDS = [
        'schema_version', 'id', 'source', 'url', 'section', 'fetched_at', 'record_hash', 'mal_id', 'anidb_id', 'imdb_id', 'type',
        'linked_records', 'titles_uk', 'titles_original', 'year_from', 'year_to', 'seasons', 'description', 'episodes_available',
        'episodes_total', 'episodes', 'has_ukrainian_dub', 'has_ukrainian_subtitles', 'audio', 'subtitles', 'translators', 'warnings',
    ];

    public function test_a_record_survives_a_round_trip(): void
    {
        $data = $this->fullRecord()->toArray();

        $this->assertSame('movie', $data['type']);
        $this->assertSame(
            ['language' => 'uk', 'type' => 'dubbed', 'type_text' => 'дубльований', 'team' => 'Команда', 'members' => ['Голос'], 'episodes_count' => 3],
            $data['audio'][0],
        );
        $this->assertSame(['language' => 'uk', 'kind' => 'signs', 'format' => 'ass', 'team' => null, 'episodes_count' => null], $data['subtitles'][0]);
        $this->assertSame(['season' => 1, 'number' => 2, 'title' => 'Серія'], $data['episodes'][0]);
        $this->assertSame(['code' => 'x', 'level' => 'review', 'message' => 'Текст'], $data['warnings'][0]);
        $this->assertSame($data, SourceRecord::fromArray($data)->toArray());
    }

    public function test_every_field_is_exported_in_a_fixed_order_even_when_empty(): void
    {
        $data = $this->emptyRecord()->toArray();

        $this->assertSame(self::FIELDS, array_keys($data));
        $this->assertNull($data['has_ukrainian_dub']);
        $this->assertNull($data['description']);
        $this->assertSame([], $data['episodes']);
    }

    public function test_hash_changes_with_the_content_but_not_with_the_download_time(): void
    {
        $data = $this->fullRecord()->toArray();
        $later = SourceRecord::fromArray([...$data, 'fetched_at' => '2027-01-01T00:00:00+00:00'])->toArray();
        $edited = SourceRecord::fromArray([...$data, 'description' => 'Інший опис'])->toArray();

        $this->assertSame($data['record_hash'], $later['record_hash']);
        $this->assertNotSame($data['record_hash'], $edited['record_hash']);
    }

    private function emptyRecord(): SourceRecord
    {
        return new SourceRecord('toloka-1', UkDataSourceEnum::Toloka, 'https://toloka.to/t1', null, '2026-12-28T00:00:00+00:00');
    }

    private function fullRecord(): SourceRecord
    {
        return new SourceRecord(
            id: 'toloka-1',
            source: UkDataSourceEnum::Toloka,
            url: 'https://toloka.to/t1',
            section: 'f127',
            fetchedAt: '2026-12-28T00:00:00+00:00',
            malId: 10,
            anidbId: 20,
            imdbId: 'tt0000030',
            type: AnimeTypeEnum::MOVIE,
            linkedRecords: ['toloka-2'],
            titlesUk: ['Назва'],
            titlesOriginal: ['Name'],
            yearFrom: 2025,
            yearTo: 2026,
            seasons: [1],
            description: 'Опис',
            episodesAvailable: 1,
            episodesTotal: 2,
            episodes: [new EpisodeTitle(1, 2, 'Серія')],
            hasUkrainianDub: true,
            hasUkrainianSubtitles: false,
            audio: [new AudioTrack('uk', DubTypeEnum::Dubbed, 'дубльований', 'Команда', ['Голос'], 3)],
            subtitles: [new SubtitleTrack('uk', SubtitleKindEnum::Signs, 'ass')],
            translators: ['Перекладач'],
            warnings: [new RecordWarning('x', DataWarningLevelEnum::Review, 'Текст')],
        );
    }
}
