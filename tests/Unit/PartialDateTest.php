<?php

namespace Tests\Unit;

use App\Integrations\Jikan\PartialDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PartialDateTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function dates(): array
    {
        return [
            'full date' => ['Mar 14, 2018', '2018-03-14', '14.03.2018'],
            'month and year' => ['Mar, 2005', '2005-03-01', '03.2005'],
            'year' => ['2003', '2003-01-01', '2003'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function notDates(): array
    {
        return ['empty' => [''], 'text' => ['Unknown'], 'impossible day' => ['Feb 31, 2005']];
    }

    #[DataProvider('dates')]
    public function test_known_part_of_the_date_is_kept(string $text, string $date, string $shown): void
    {
        $parsed = PartialDate::fromMal($text);

        $this->assertNotNull($parsed);
        $this->assertSame($date, $parsed->format('Y-m-d'));
        $this->assertSame($shown, $parsed->precision->format(CarbonImmutable::instance($parsed)));
    }

    #[DataProvider('notDates')]
    public function test_other_text_is_not_a_date(string $text): void
    {
        $this->assertNull(PartialDate::fromMal($text));
    }
}
