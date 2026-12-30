<?php

namespace Tests\Unit;

use App\Domain\AnimeImport\Dto\CatalogEntryDto;
use App\Domain\AnimeImport\OfflineCatalog\OfflineCatalogReader;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class OfflineCatalogReaderTest extends TestCase
{
    private string $path;

    /** @return array<string, array{array<string, mixed>, string, mixed}> */
    public static function fieldValues(): array
    {
        return [
            'TV' => [['type' => 'TV'], 'type', AnimeTypeEnum::TV],
            'movie' => [['type' => 'MOVIE'], 'type', AnimeTypeEnum::MOVIE],
            'OVA' => [['type' => 'OVA'], 'type', AnimeTypeEnum::OVA],
            'ONA' => [['type' => 'ONA'], 'type', AnimeTypeEnum::ONA],
            'special' => [['type' => 'SPECIAL'], 'type', AnimeTypeEnum::SPECIAL],
            'unknown type' => [['type' => 'UNKNOWN'], 'type', AnimeTypeEnum::UNKNOWN],
            'finished' => [['status' => 'FINISHED'], 'status', AnimeStatusEnum::FINISHED],
            'ongoing' => [['status' => 'ONGOING'], 'status', AnimeStatusEnum::AIRING],
            'upcoming' => [['status' => 'UPCOMING'], 'status', AnimeStatusEnum::NOT_YET_AIRED],
            'unknown status' => [['status' => 'UNKNOWN'], 'status', null],
            'episodes' => [['episodes' => 12], 'episodeCount', 12],
            'no episodes' => [['episodes' => 0], 'episodeCount', null],
            'duration is rounded down' => [['duration' => ['value' => 1439, 'unit' => 'SECONDS']], 'duration', 23],
            'duration under a minute' => [['duration' => ['value' => 59, 'unit' => 'SECONDS']], 'duration', null],
            'no duration' => [['duration' => null], 'duration', null],
            'MAL poster' => [['picture' => 'https://cdn.myanimelist.net/images/anime/1/1.jpg'], 'imageUrl', 'https://cdn.myanimelist.net/images/anime/1/1.jpg'],
            'placeholder poster' => [['picture' => 'https://raw.githubusercontent.com/manami-project/anime-offline-database/master/pics/no_pic.png'], 'imageUrl', null],
            'similar host' => [['picture' => 'https://cdn.myanimelist.net.example.test/1.jpg'], 'imageUrl', null],
            'median score' => [['score' => ['arithmeticMean' => 6.1, 'median' => 7.25]], 'score', 7.25],
            'no score' => [['score' => null], 'score', null],
            'hentai' => [['tags' => ['school', 'hentai']], 'isHentai', true],
            'other tags' => [['tags' => ['not hentai', 'ecchi']], 'isHentai', false],
        ];
    }

    public function test_broken_lines_are_described_and_the_next_ones_are_read(): void
    {
        $lines = $this->read('{"sources":["https://myanimelist.net/', $this->line(['title' => ' ']), $this->line(['type' => 'PODCAST']), '', $this->line());

        $this->assertSame([2, 3, 4, 6], array_keys($lines));
        $this->assertIsString($lines[2]);
        $this->assertSame('No title', $lines[3]);
        $this->assertSame('Unknown type: PODCAST', $lines[4]);
        $this->assertInstanceOf(CatalogEntryDto::class, $lines[6]);
    }

    public function test_ids_are_split_between_mal_and_other_sites(): void
    {
        $entry = $this->entry(['sources' => [
            'https://anidb.net/anime/4563',
            'https://animecountdown.com/123',
            'https://myanimelist.net/anime/1535',
            'https://anime-planet.com/anime/death-note',
            'https://myanimelist.net/anime/2994',
        ]]);

        $this->assertSame([1535, 2994], $entry->malIds);
        $this->assertSame([
            ['site' => AnimeExternalSiteEnum::AniDb, 'id' => '4563'],
            ['site' => AnimeExternalSiteEnum::AnimePlanet, 'id' => 'death-note'],
        ], $entry->externalIds);
    }

    public function test_missing_file_is_reported(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot read');

        iterator_to_array(new OfflineCatalogReader()->read($this->path . '.missing'));
    }

    #[DataProvider('fieldValues')]
    public function test_reads_a_field(array $data, string $property, mixed $expected): void
    {
        $this->assertSame($expected, $this->entry($data)->{$property});
    }

    public function test_season_needs_both_a_name_and_a_year(): void
    {
        $season = function (array $value): array {
            $entry = $this->entry(['animeSeason' => $value]);

            return [$entry->season, $entry->year];
        };

        $this->assertSame([SeasonOfYearEnum::Fall, 2006], $season(['season' => 'FALL', 'year' => 2006]));
        $this->assertSame([null, null], $season(['season' => 'UNDEFINED', 'year' => 2006]));
        $this->assertSame([null, null], $season(['season' => 'WINTER']));
    }

    public function test_skips_the_metadata_and_keeps_the_title_and_synonyms(): void
    {
        $lines = $this->read($this->line(['title' => 'Death Note', 'synonyms' => ['DN', 'Зошит смерті']]));

        $this->assertSame([2], array_keys($lines));
        $this->assertSame('Death Note', $lines[2]->title);
        $this->assertSame(['DN', 'Зошит смерті'], $lines[2]->synonyms);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = (string) tempnam(sys_get_temp_dir(), 'catalog');
    }

    protected function tearDown(): void
    {
        unlink($this->path);

        parent::tearDown();
    }

    /** @param array<string, mixed> $data */
    private function entry(array $data): CatalogEntryDto
    {
        $entry = $this->read($this->line($data))[2];
        $this->assertInstanceOf(CatalogEntryDto::class, $entry);

        return $entry;
    }

    /** @param array<string, mixed> $data */
    private function line(array $data = []): string
    {
        return json_encode([
            'sources' => ['https://myanimelist.net/anime/1535'],
            'title' => 'Death Note',
            'type' => 'TV',
            'episodes' => 37,
            'status' => 'FINISHED',
            'animeSeason' => ['season' => 'UNDEFINED'],
            'picture' => '',
            'synonyms' => [],
            'tags' => [],
            ...$data,
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array<int, CatalogEntryDto|string> */
    private function read(string ...$lines): array
    {
        file_put_contents($this->path, implode("\n", ['{"$schema":"https://example.test","lastUpdate":"2026-07-04"}', ...$lines]) . "\n");

        return iterator_to_array(new OfflineCatalogReader()->read($this->path));
    }
}
