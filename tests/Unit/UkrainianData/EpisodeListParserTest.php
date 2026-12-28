<?php

namespace Tests\Unit\UkrainianData;

use App\Services\UkrainianData\Dto\EpisodeTitle;
use App\Services\UkrainianData\Support\EpisodeListParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EpisodeListParserTest extends TestCase
{
    /**
     * @return array<string, array{string, list<array{int|null, int, string}>}>
     */
    public static function lines(): array
    {
        return [
            'range with a word' => ['1-12 серії', []],
            'range with a note' => ['01-12 (озвучено)', []],
            'range with a total' => ['1-12 із 24', []],
            'spaced range' => ['1 - 12 серії', []],
            'double episode' => ['01-02. Подвійна серія', [[null, 1, 'Подвійна серія'], [null, 2, 'Подвійна серія']]],
            'running time' => ['01. 23:40', []],
            'title that starts with a number' => ['1 - 12 місяців', [[null, 1, '12 місяців']]],
            'title that starts with a time' => ['01. 23:40, північ', [[null, 1, '23:40, північ']]],
        ];
    }

    public function test_a_season_heading_may_have_extra_words(): void
    {
        $this->assertSame(
            [[1, 1, 'Альфа'], [2, 1, 'Гамма'], [3, 1, 'Дельта']],
            $this->read(['Сезон 1 (серії 1-12)', '1. Альфа', 'Сезон 2: Місто', '1. Гамма', '3 сезон - Море', '1. Дельта']),
        );
        $this->assertNull(EpisodeListParser::season('Сезон 1-2'));
        $this->assertNull(EpisodeListParser::season('Сезон 2: скріншоти'));
    }

    /**
     * @param list<array{int|null, int, string}> $expected
     */
    #[DataProvider('lines')]
    public function test_ranges_and_times_are_not_titles(string $line, array $expected): void
    {
        $this->assertSame($expected, $this->read([$line]));
    }

    /**
     * @param list<string> $lines
     *
     * @return list<array{int|null, int, string}>
     */
    private function read(array $lines): array
    {
        return array_map(static fn (EpisodeTitle $episode): array => [$episode->season, $episode->number, $episode->title], EpisodeListParser::parse($lines, null));
    }
}
