<?php

namespace Tests\Unit\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Checks\CopiedPhraseFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CopiedPhraseFinderTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string, 2: string, 3?: list<string>}>
     */
    public static function phrases(): array
    {
        return [
            'four words are allowed' => [null, 'Старий кіт спить удень завжди', 'Старий кіт спить удень інколи'],
            'five words' => ['старий кіт спить удень завжди', 'Наш старий кіт спить удень завжди сам', 'Їхній старий кіт спить удень завжди з ними'],
            'the longest phrase wins' => [
                'два три чотири пʼять шість сім вісім',
                'а б в г ґ потім два три чотири пʼять шість сім вісім',
                'а б в г ґ інакше два три чотири пʼять шість сім вісім',
            ],
            'case, punctuation and dashes do not hide a copy' => [
                'Кіт — старий детектив — шукає мишу',
                'Кіт — старий детектив — шукає мишу',
                'КІТ - старий, детектив: шукає мишу!',
            ],
            'apostrophes do not hide a copy' => ["память і обов'язок ведуть героя", "память і обов'язок ведуть героя", 'память і обов’язок ведуть героя'],
            'letter apostrophe' => ['Його імʼя знає кожен тут', 'Його імʼя знає кожен тут', "Його ім'я знає кожен тут"],
            'a name breaks the phrase' => [null, 'разом із Джінші вона шукає отруту', 'разом із Джінші вона шукає отруту', ['Джінші']],
            'a declined name breaks the phrase' => [null, 'вона служить Лакану при дворі імператора', 'вона служить Лакану при дворі імператора', ['Лакан']],
            'every word of a long name' => [null, 'там Едвард Елрік шукає камінь мудреців', 'там Едвард Елрік шукає камінь мудреців', ['Едвард Елрік']],
            'a short name does not hide other words' => ['лівий берег ріки зовсім порожній', 'лівий берег ріки зовсім порожній', 'лівий берег ріки зовсім порожній', ['Лі']],
            'ordinary words of a long term do not hide a copy' => [
                'вона шукає зниклих сестер біля темного озера',
                'вона шукає зниклих сестер біля темного озера',
                'вона шукає зниклих сестер біля темного озера',
                ['Ліс зниклих сестер'],
            ],
            'empty text' => [null, '', 'щось у джерелі тут є завжди'],
        ];
    }

    /**
     * @param list<string> $names
     */
    #[DataProvider('phrases')]
    public function test_it_finds_five_or_more_shared_words(?string $expected, string $text, string $source, array $names = []): void
    {
        $this->assertSame($expected, (new CopiedPhraseFinder())->find($text, [$source], $names));
    }

    public function test_phrases_are_not_joined_across_sources(): void
    {
        $this->assertNull((new CopiedPhraseFinder())->find('один два три чотири пʼять', ['один два три', 'три чотири пʼять'], []));
    }
}
