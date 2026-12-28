<?php

namespace App\Domain\AnimeDescriptions\Checks;

/**
 * Finds words that go in the same order in the new text and in a source.
 */
class CopiedPhraseFinder
{
    /** Shorter stems match too many ordinary words. */
    private const int MIN_STEM = 4;

    /** Four shared words in a row are allowed. */
    private const int MIN_WORDS = 5;

    /**
     * @param list<string> $sources
     * @param list<string> $names names and terms, which cannot be said in other words and so break a phrase
     *
     * @return string|null the longest shared phrase as it is written in the text
     */
    public function find(string $text, array $sources, array $names): ?string
    {
        $names = array_merge(...array_map($this->nameWords(...), $names));
        $words = $this->words($text, $names);
        $bestLength = 0;
        $bestStart = 0;

        foreach ($sources as $source) {
            $sourceWords = $this->words($source, $names);
            $index = [];

            for ($position = 0; $position + self::MIN_WORDS <= count($sourceWords); $position++) {
                $index[$this->key($sourceWords, $position)][] = $position;
            }

            for ($start = 0; $start + self::MIN_WORDS <= count($words); $start++) {
                foreach ($index[$this->key($words, $start)] ?? [] as $position) {
                    $length = $this->sharedLength($words, $start, $sourceWords, $position);

                    if ($length > $bestLength) {
                        [$bestLength, $bestStart] = [$length, $start];
                    }
                }
            }
        }

        if ($bestLength < self::MIN_WORDS) {
            return null;
        }

        $last = $words[$bestStart + $bestLength - 1];

        return substr($text, $words[$bestStart]['start'], $last['end'] - $words[$bestStart]['start']);
    }

    /**
     * @param list<string> $names
     */
    private function isName(string $word, array $names): bool
    {
        foreach ($names as $name) {
            if ($word === $name) {
                return true;
            }

            $stem = (string) preg_replace('/[аеєиіїоуюяйь]+$/u', '', $name);

            if (mb_strlen($stem) >= self::MIN_STEM && str_starts_with($word, $stem) && mb_strlen($word) - mb_strlen($stem) <= 3) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{word: string|null, start: int, end: int}> $words
     */
    private function key(array $words, int $start): string
    {
        return implode(' ', array_map(
            static fn (array $item): string => $item['word'] ?? '',
            array_slice($words, $start, self::MIN_WORDS),
        ));
    }

    /**
     * Lowercase words of a long term are ordinary words: alone they do not break a phrase.
     *
     * @return list<string>
     */
    private function nameWords(string $name): array
    {
        $words = $this->words($name, []);
        $result = [];

        foreach ($words as $item) {
            if ($item['word'] !== null && (count($words) === 1 || preg_match('/^\p{Lu}/u', substr($name, $item['start'])) === 1)) {
                $result[] = $item['word'];
            }
        }

        return $result;
    }

    /**
     * @param list<array{word: string|null, start: int, end: int}> $words
     * @param list<array{word: string|null, start: int, end: int}> $sourceWords
     */
    private function sharedLength(array $words, int $start, array $sourceWords, int $position): int
    {
        $length = 0;

        while (
            isset($words[$start + $length]['word'], $sourceWords[$position + $length]['word'])
            && $words[$start + $length]['word'] === $sourceWords[$position + $length]['word']
        ) {
            $length++;
        }

        return $length;
    }

    /**
     * Case, stress marks and the kind of apostrophe do not matter.
     *
     * @param list<string> $names
     *
     * @return list<array{word: string|null, start: int, end: int}> byte offsets; the word is null for a name
     */
    private function words(string $text, array $names): array
    {
        preg_match_all('/[\p{L}\p{N}\x{301}]+(?:[\'’ʼ`‘][\p{L}\p{N}\x{301}]+)*/u', $text, $matches, PREG_OFFSET_CAPTURE);
        $words = [];

        foreach ($matches[0] as [$match, $offset]) {
            $word = mb_strtolower((string) preg_replace('/[\'’ʼ`‘\x{301}]/u', '', $match));
            $words[] = ['word' => $this->isName($word, $names) ? null : $word, 'start' => $offset, 'end' => $offset + strlen($match)];
        }

        return $words;
    }
}
