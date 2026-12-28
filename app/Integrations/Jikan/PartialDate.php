<?php

namespace App\Integrations\Jikan;

use App\Domain\Catalog\Enums\DatePrecisionEnum;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A MAL date that may lack the day or the month: "Mar 14, 2018", "Mar, 2005" or "2003".
 */
final class PartialDate extends DateTimeImmutable
{
    private const array FORMATS = [
        '!M j, Y' => DatePrecisionEnum::Day,
        '!M, Y' => DatePrecisionEnum::Month,
        '!Y' => DatePrecisionEnum::Year,
    ];

    public DatePrecisionEnum $precision = DatePrecisionEnum::Day;

    public static function fromMal(string $text): ?self
    {
        foreach (self::FORMATS as $format => $precision) {
            $date = self::createFromFormat($format, trim($text), new DateTimeZone('UTC'));
            if ($date && ! self::getLastErrors()) {
                $date->precision = $precision;

                return $date;
            }
        }

        return null;
    }
}
