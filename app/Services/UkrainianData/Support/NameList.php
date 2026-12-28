<?php

namespace App\Services\UkrainianData\Support;

/**
 * Splits credits like "Gwean, Maslinka та Moon" into names.
 */
class NameList
{
    /**
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        $names = preg_split('/\s*,\s*(?:та\s+)?|\s+(?:та|і|й|&)\s+/u', TextNormalizer::clean($text)) ?: [];
        $names = array_map(static fn (string $name): string => trim($name, " \t.;:"), $names);

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => $name !== '')));
    }
}
