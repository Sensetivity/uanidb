<?php

namespace Tests\Unit\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Services\UkrainianData\Support\TitleParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TitleParserTest extends TestCase
{
    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function seasonLists(): array
    {
        return [
            'list before the word' => ['Привид в латах: Синдром самітника (1, 2 сезони) / Ghost in the Shell: Stand Alone Complex (2002-2004)', [1, 2]],
            'range before the word' => ['Назва (1-2 сезон) / Name (2020)', [1, 2]],
            'number of seasons' => ['Назва (3 сезони, 36 серій) / Name (2020)', [1, 2, 3]],
            'number of episodes' => ['Назва (Сезон 1, 12 серій) / Name (2020)', [1]],
            'episodes without a word' => ['Назва (Сезон 1, 01-12) / Name (2020)', [1]],
            'episode range before the word' => ['Назва (Сезон 2, 13-24 серії) / Name (2020)', [2]],
            'number in the name' => ['Зона 88, 2 сезон / Area 88 (2020)', [2]],
            'range after the word' => ['Назва (Сезони 1-3) / Name (2020)', [1, 2, 3]],
        ];
    }

    /**
     * @param list<int> $seasons
     */
    #[DataProvider('seasonLists')]
    public function test_it_reads_seasons_written_in_different_ways(string $title, array $seasons): void
    {
        $this->assertSame($seasons, (new TitleParser())->parse($title)->seasons);
    }

    #[DataProvider('types')]
    public function test_it_reads_the_type_only_when_the_title_states_it(string $title, ?AnimeTypeEnum $type): void
    {
        $this->assertSame($type, (new TitleParser())->parse($title)->type);
    }

    /**
     * @param list<string> $ukrainian
     * @param list<string> $original
     * @param array{int|null, int|null} $years
     * @param list<int> $seasons
     * @param array{int|null, int|null} $episodes
     */
    #[DataProvider('titles')]
    public function test_it_splits_a_release_title(string $title, array $ukrainian, array $original, array $years, array $seasons, array $episodes): void
    {
        $parsed = (new TitleParser())->parse($title);

        $this->assertSame($ukrainian, $parsed->titlesUk);
        $this->assertSame($original, $parsed->titlesOriginal);
        $this->assertSame($years, [$parsed->yearFrom, $parsed->yearTo]);
        $this->assertSame($seasons, $parsed->seasons);
        $this->assertSame($episodes, [$parsed->episodesAvailable, $parsed->episodesTotal]);
    }

    /**
     * @return array<string, array{string, list<string>, list<string>, array{int|null, int|null}, list<int>, array{int|null, int|null}}>
     */
    public static function titles(): array
    {
        return [
            'season with episode range' => [
                'Багряна маска (Сезон 1; серії 01-12 з 24) / Shuiro no Kamen (Season 1) (2026) WEB-DL 1080p Ukr/Jap | Sub Ukr',
                ['Багряна маска'], ['Shuiro no Kamen'], [2026, 2026], [1], [12, 24],
            ],
            'pipe separator without a year' => [
                'Весілля світлячків (1 сезон) | Hotaru no Yomeiri (1 season)(10 із 12) WEB-DL Ukr/jap | Sub Ukr.',
                ['Весілля світлячків'], ['Hotaru no Yomeiri'], [null, null], [1], [10, 12],
            ],
            'slash inside a name and several seasons' => [
                'Ранма 1/2 (Сезон 1,2,3) / Ranma 1/2 (Season 1,2,3) (2024-2026) WEB-DL 1080p H.265',
                ['Ранма 1/2'], ['Ranma 1/2'], [2024, 2026], [1, 2, 3], [null, null],
            ],
            'episode range next to the season number' => [
                'Про моє переродження в слиз (Сезон 4, 1-24 з ???) / Tensei shitara Slime Datta Ken (Season 4) (2026) WEBDLRip 1080p H.264',
                ['Про моє переродження в слиз'], ['Tensei shitara Slime Datta Ken'], [2026, 2026], [4], [24, null],
            ],
            'seasons listed separately' => [
                'Реальна дівчина (Сезон 1, Сезон 2: 01-06 з 12) / 3D Kanojo Real Girl (Season 1) (2018) BDRip 1080p',
                ['Реальна дівчина'], ['3D Kanojo Real Girl'], [2018, 2018], [1, 2], [6, 12],
            ],
            'two Ukrainian names' => [
                'Бруд до бруду (Сезон 2) / Дорохедоро / Dorohedoro (Season 2) (2026)',
                ['Бруд до бруду', 'Дорохедоро'], ['Dorohedoro'], [2026, 2026], [2], [null, null],
            ],
            'square brackets and Japanese script' => [
                'Самурай Чамплу / Samurai Champloo / サムライチャンプルー [1-26 із 26] (2004) DVDRip Ukr/Jap',
                ['Самурай Чамплу'], ['Samurai Champloo', 'サムライチャンプルー'], [2004, 2004], [], [26, 26],
            ],
            'technical words before the year' => [
                'Найкраще у світі перше кохання / Sekai-ichi Hatsukoi (серії 01-12 з 12) HDTVRip (2011)',
                ['Найкраще у світі перше кохання'], ['Sekai-ichi Hatsukoi'], [2011, 2011], [], [12, 12],
            ],
            'single episode count and Latin C in the Ukrainian word' => [
                'Весілля світлячків (Cерії 11 з 12) / Hotaru no Yomeiri (2026) WEBDLRip 1080p',
                ['Весілля світлячків'], ['Hotaru no Yomeiri'], [2026, 2026], [], [11, 12],
            ],
            'unknown total' => [
                'Чорна Конюшина (Сезон 2, серії 12 з ХХ) / Black Clover (Season 2) (2026) WEBDLRip 1080p',
                ['Чорна Конюшина'], ['Black Clover'], [2026, 2026], [2], [12, null],
            ],
            'slug-like name' => [
                'Toaru_Anbu_no_Item', [], ['Toaru Anbu no Item'], [null, null], [], [null, null],
            ],
            'Latin Ukrainian name stays first' => [
                'ГРАНДІК / GRANDEEK (2000) DVDRip 480p Jap | sub Ukr',
                ['ГРАНДІК'], ['GRANDEEK'], [2000, 2000], [], [null, null],
            ],
            'original name first' => [
                'Kidou Senshi Gundam: Thunderbolt / Мобільна броня Ґандам. Грозовий сектор (2016)',
                ['Мобільна броня Ґандам. Грозовий сектор'], ['Kidou Senshi Gundam: Thunderbolt'], [2016, 2016], [], [null, null],
            ],
            'slash without spaces between scripts' => [
                'Доля/Ніч битви: усі рути ведуть до погибелі./Fate/stay night (2021)(Сезон 2) WEBRip',
                ['Доля/Ніч битви: усі рути ведуть до погибелі.'], ['Fate/stay night'], [2021, 2021], [2], [null, null],
            ],
            'year in square brackets and release tags' => [
                'Джюоосей / Ju Oh Sei [TV+OAD] [2006] HDTVRip 720p',
                ['Джюоосей'], ['Ju Oh Sei'], [2006, 2006], [], [null, null],
            ],
            'words after the year' => [
                'Хлопчик, що бачив вітер / Kaze wo Mita Shounen (2000) DVDUpscale 768p [DeNoised] Ukr/Jap [HWP]',
                ['Хлопчик, що бачив вітер'], ['Kaze wo Mita Shounen'], [2000, 2000], [], [null, null],
            ],
            'year after each name' => [
                'Назва (2012) / Name (2012)',
                ['Назва'], ['Name'], [2012, 2012], [], [null, null],
            ],
            'HTML entities' => [
                'Сім&#8217;я шпигуна (Сезон 2) / Spy x Family (Season2) (2022)',
                ['Сім’я шпигуна'], ['Spy x Family'], [2022, 2022], [2], [null, null],
            ],
        ];
    }

    /**
     * @return array<string, array{string, AnimeTypeEnum|null}>
     */
    public static function types(): array
    {
        return [
            'season number' => ['Назва (Сезон 2) / Name (Season 2) (2026)', AnimeTypeEnum::TV],
            'movie' => ['Назва. Фільм другий / Name Movie 2 (2026)', AnimeTypeEnum::MOVIE],
            'gekijouban' => ['Назва / Gekijouban Name (2008)', AnimeTypeEnum::MOVIE],
            'ova' => ['Назва ОВА / Name OVA (2010)', AnimeTypeEnum::OVA],
            'ova in square brackets' => ['Прихисток янгола / Angel Sanctuary [OVA] (1-3 з 3) (2000) DVDRip', AnimeTypeEnum::OVA],
            'ona' => ['Назва / Name ONA (2022)', AnimeTypeEnum::ONA],
            'extras next to a season' => ['Назва / Name (сезон 1 + 2 спецвипуски + 2 ОВА) (2013) BDRip', AnimeTypeEnum::TV],
            'not stated' => ['Назва / Name (1-6 з 6) (1994)', null],
        ];
    }
}
