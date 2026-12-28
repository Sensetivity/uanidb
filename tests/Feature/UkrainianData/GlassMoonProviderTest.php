<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Dto\SourceRecord;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\Providers\GlassMoonProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GlassMoonProviderTest extends TestCase
{
    private const CATEGORIES = [['id' => 97, 'slug' => 'all-anime'], ['id' => 113, 'slug' => 'anime-films']];

    public function test_a_movie_series_list_is_not_an_episode_list(): void
    {
        $record = $this->parse('Назва. Частина 4 / Name (2008)', [113], '<p>Тривалість: 00:45:22</p><p>Перелік фільмів</p><p>01. Перша частина<br />02. Друга частина</p>' . $this->technical('<p>Аудіо: Ukr</p>'));

        $this->assertSame([], $record->episodes);
        $this->assertSame(AnimeTypeEnum::MOVIE, $record->type);
        $this->assertSame([], $record->seasons);
        $this->assertFalse($record->hasUkrainianSubtitles);
    }

    public function test_a_note_after_the_description_does_not_erase_it(): void
    {
        $text = 'Перший абзац опису, який має достатню довжину для опису аніме.';
        $record = $this->parse('Назва / Name (2021)', [97], "<p><img src=\"view.png\"> 199</p><p>{$text}</p><p>Рік потому все змінилося.</p><p>Субтитри українською доступні у контейнері mkv разом з озвученням</p>");

        $this->assertSame("{$text}\nРік потому все змінилося.", $record->description);
    }

    public function test_a_page_becomes_a_record(): void
    {
        $record = $this->parse('Test_Name', [97], '<h1 style="x"><strong>Тестова назва (сезон 2)</strong></h1><hr />'
            . '<p><strong>Рік виходу:</strong> <a href="/category/2026">2026</a></p><p><strong>Жанр:</strong> екшен</p><p><strong>Кількість серій:</strong> 12</p>'
            . '<p><strong>Тривалість серії:</strong> ~24 хв.</p><p><strong>Озвучування:</strong> Голос, Друга, Третій [AniUA]</p><p><strong>Переклад:</strong> Перекладач</p>'
            . '<p><img src="view.png"> 49</p><p><span class="postbody">Це опис тестового аніме, який достатньо довгий, щоб бути описом.</span></p>'
            . '<div class="wppb-wrapper"><div class="inside">озвучено 1 з 12</div></div><p>Цінуєш нашу роботу? ПІДТРИМАЙ НАС</p>'
            . $this->technical('<p>Аудіо-1: Ukr, AAC, 2.0ch</p><p>Аудіо-2: Jap, AAC</p><p>Субтитри: повні, ass</p>')
            . '<a href="https://toloka.to/t690071">реліз на Hurtom</a>');

        $this->assertSame([['Тестова назва'], ['Test Name'], 2026, [2]], [$record->titlesUk, $record->titlesOriginal, $record->yearFrom, $record->seasons]);
        $this->assertSame([1, 12], [$record->episodesAvailable, $record->episodesTotal]);
        $this->assertSame('Це опис тестового аніме, який достатньо довгий, щоб бути описом.', $record->description);
        $this->assertSame(['uk', null, null, 'Glass Moon', ['Голос', 'Друга', 'Третій [AniUA]'], null], array_values($record->audio[0]->toArray()));
        $this->assertSame('ja', $record->audio[1]->language);
        $this->assertSame(['uk', 'full', 'ass', 'Glass Moon', null], array_values($record->subtitles[0]->toArray()));
        $this->assertSame(['Перекладач'], $record->translators);
        $this->assertSame(['toloka-690071'], $record->linkedRecords);
        $this->assertTrue($record->hasUkrainianDub);
        $this->assertTrue($record->hasUkrainianSubtitles);
    }

    public function test_a_page_without_technical_data_leaves_availability_unknown(): void
    {
        $record = $this->parse('Назва / Name (2008)', [97], '<p>Жанр: драма</p>');

        $this->assertNull($record->hasUkrainianDub);
        $this->assertNull($record->hasUkrainianSubtitles);
    }

    public function test_a_placeholder_is_not_a_description(): void
    {
        $record = $this->parse('Назва / Name (2026)', [97], '<p>Рік виходу: 2026</p><p><img src="view.png"> 22</p><p>БУДЕ</p><p>озвучено 1 з</p><p>Цінуєш нашу роботу? ПІДТРИМАЙ НАС</p>');

        $this->assertNull($record->description);
    }

    public function test_a_wrong_api_answer_is_an_error(): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['*/categories*' => Http::response(self::CATEGORIES), '*/pages*' => Http::response('<html>Checking your browser</html>')]);

        $this->expectException(SourceRequestException::class);

        iterator_to_array(app(GlassMoonProvider::class)->pages(), false);
    }

    public function test_accordion_headings_are_episode_titles(): void
    {
        $record = $this->parse('Назва (Сезон 2) / Name (Season 2) (2022)', [97], $this->technical('') . '<div class="su-accordion">'
            . $this->spoiler('01 - Зима / Друга частина', '<a href="https://example.com/x.torrent">torrent</a>') . $this->spoiler('02 - Весна', '') . '</div>');

        $this->assertSame([[2, 1, 'Зима / Друга частина'], [2, 2, 'Весна']], array_map(static fn ($episode): array => [$episode->season, $episode->number, $episode->title], $record->episodes));
    }

    public function test_an_empty_episode_count_does_not_take_the_next_line(): void
    {
        $record = $this->parse('Назва / Name (2026)', [97], '<p>Кількість серій:</p><p>Тривалість серії: ~24 хв.</p><p>озвучено 1 з</p>');

        $this->assertSame([1, null], [$record->episodesAvailable, $record->episodesTotal]);
    }

    public function test_both_categories_are_listed_once_with_their_content(): void
    {
        $this->fakeApi([
            1 => [$this->page(1, 'Перша / One (2026)', [97]), $this->page(2, 'Друга / Two (2026)', [97, 113])],
            2 => [$this->page(3, 'Третя / Three (2026)', [113])],
        ]);
        $provider = app(GlassMoonProvider::class);

        $references = [...$provider->pages()];
        $page = $provider->download($references[0]);

        $this->assertSame(
            [['glassmoon-1', 'all-anime'], ['glassmoon-2', 'all-anime'], ['glassmoon-3', 'anime-films']],
            array_map(static fn (PageRef $reference): array => [$reference->id, $reference->section], $references),
        );
        $this->assertSame(['2026-12-14T06:26:12', 'https://gwean-maslinka.kiev.ua/page-1'], [$references[0]->version, $references[0]->url]);
        $this->assertStringContainsString('Перша / One (2026)', $page->html);
        Http::assertSentCount(3);
        Http::assertSent(static fn (Request $request): bool => str_contains(urldecode($request->url()), 'categories=97,113') && str_contains($request->url(), 'page=2'));
    }

    public function test_labels_may_stand_between_the_view_counter_and_the_description(): void
    {
        $text = 'Це опис тестового аніме, який достатньо довгий, щоб бути описом.';
        $record = $this->parse('Назва / Name (2008)', [97], "<p><img src=\"view.png\"> 4580</p><p>Озвучення та переклад: Перша &amp; Другий</p><p>Постер: Хтось</p><p>{$text}</p>");

        $this->assertSame($text, $record->description);
        $this->assertSame([['Перша', 'Другий'], ['Перша', 'Другий']], [$record->audio[0]->members, $record->translators]);
    }

    #[TestWith(['<p>Текст читали: Перша &amp; Другий</p>', []])]
    #[TestWith(['<p>Переклад та озвучення:<br /> Перша &amp; Другий</p>', ['Перша', 'Другий']])]
    #[TestWith(['<p>Озвучення: Перша та Другий</p>', []])]
    public function test_older_pages_name_the_voices_differently(string $html, array $translators): void
    {
        $record = $this->parse('Назва / Name (2008)', [97], $html . $this->technical('<p>Аудіо: Ukr, FLAC</p><p>Субтитри: Написи, .ass</p>'));

        $this->assertSame(['Перша', 'Другий'], $record->audio[0]->members);
        $this->assertSame($translators, $record->translators);
        $this->assertSame('signs', $record->subtitles[0]->kind?->value);
        $this->assertFalse($record->hasUkrainianSubtitles);
    }

    #[TestWith(['glassmoon-5', 'pages/5'])]
    #[TestWith(['https://gwean-maslinka.kiev.ua/some-page', 'slug=some-page'])]
    public function test_one_page_is_found_by_number_or_address(string $input, string $expected): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        $page = $this->page(5, 'Назва / Name (2026)', [97]);
        Http::fake([
            '*/wp-json/wp/v2/categories*' => Http::response(self::CATEGORIES),
            '*/wp-json/wp/v2/pages/5*' => Http::response($page),
            '*/wp-json/wp/v2/pages?*' => Http::response([$page]),
        ]);

        $this->assertSame('glassmoon-5', app(GlassMoonProvider::class)->reference($input)->id);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), $expected));
    }

    public function test_search_is_limited_to_the_anime_categories(): void
    {
        $this->fakeApi([1 => [$this->page(5, 'Назва / Name (2026)', [97])]]);

        $references = [...app(GlassMoonProvider::class)->search('Lucky Star')];

        $this->assertSame(['glassmoon-5'], array_map(static fn (PageRef $reference): string => $reference->id, $references));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'search=Lucky%20Star') && str_contains(urldecode($request->url()), 'categories=97,113'));
    }

    public function test_spelling_variants_of_labels_are_read(): void
    {
        $record = $this->parse('Назва / Name (2006)', [97], '<p>Кількість серії: 13</p><p>Ролі озвучили: Перша, Другий</p>');

        $this->assertSame(13, $record->episodesTotal);
        $this->assertSame(['Перша', 'Другий'], $record->audio[0]->members);
    }

    public function test_the_description_may_stand_before_the_view_counter(): void
    {
        $text = 'Це опис тестового аніме, який достатньо довгий, щоб бути описом.';
        $record = $this->parse('Назва / Name (2017)', [97], "<p>Озвучення: Перша</p><p>{$text}</p><p><img src=\"view.png\"> 1562</p><p>Цінуєш нашу роботу? ПІДТРИМАЙ НАС</p>");

        $this->assertSame($text, $record->description);
    }

    public function test_the_description_starts_after_the_view_counter(): void
    {
        $record = $this->parse('Назва / Name (2021)', [113], '<p><strong>Режисер:</strong><br /><span class="postbody">Перший Режисер, Другий Режисер, Третій Режисер, Четвертий Режисер</span></p>'
            . '<p><img src="view.png"> 199</p><p>Історія перша</p><p>Опис першої історії, який має достатню довжину для опису аніме.</p><p>Цінуєш нашу роботу? ПІДТРИМАЙ НАС</p>'
            . $this->technical('<p>Аудіо: Ukr</p>') . '<p>Інтерв’ю з автором серії романів щодо екранізації його творів, частина перша</p>');

        $this->assertSame("Історія перша\nОпис першої історії, який має достатню довжину для опису аніме.", $record->description);
    }

    public function test_the_original_title_may_be_followed_by_a_season(): void
    {
        $record = $this->parse('Назва (6 cезон)', [97], '<h1>Назва</h1><p>Name Chou (6 cезон)</p><p>Рік виходу: 2017</p>');

        $this->assertSame([['Name Chou'], [6]], [$record->titlesOriginal, $record->seasons]);
    }

    public function test_the_original_title_may_be_under_the_heading(): void
    {
        $record = $this->parse('Назва. Фільм перший', [113], '<h1>Назва. Фільм 1</h1><p>Name: Dai Ichi Shou</p><p>Жанр: містика</p><p>Закадрове озвучення: Перша &amp; Другий</p>' . $this->technical('<p>Аудіо: Ukr</p>'));

        $this->assertSame(['Name: Dai Ichi Shou'], $record->titlesOriginal);
        $this->assertSame(['Перша', 'Другий'], $record->audio[0]->members);
    }

    public function test_the_original_title_may_have_a_label(): void
    {
        $record = $this->parse('Назва (2008)', [97], '<h1>Назва</h1><p>Жанр: драма</p><p>Оригінальна назва: Name no Musume</p><p>Озвучили: Перша</p>');

        $this->assertSame([['Name no Musume'], ['Перша']], [$record->titlesOriginal, $record->audio[0]->members]);
    }

    /**
     * @param array<int, list<array<string, mixed>>> $pages
     */
    private function fakeApi(array $pages): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        $sequence = Http::sequence();

        foreach ($pages as $page) {
            $sequence->push($page, 200, ['X-WP-TotalPages' => (string) count($pages)]);
        }

        Http::fake(['*/wp-json/wp/v2/categories*' => Http::response(self::CATEGORIES), '*/wp-json/wp/v2/pages*' => $sequence]);
    }

    /**
     * @param list<int> $categories
     *
     * @return array<string, mixed>
     */
    private function page(int $id, string $title, array $categories, string $content = '<p>Текст</p>'): array
    {
        return [
            'id' => $id, 'slug' => "page-{$id}", 'link' => "https://gwean-maslinka.kiev.ua/page-{$id}", 'modified' => '2026-12-14T06:26:12',
            'title' => ['rendered' => $title], 'content' => ['rendered' => $content], 'categories' => $categories,
        ];
    }

    /**
     * @param list<int> $categories
     */
    private function parse(string $title, array $categories, string $content): SourceRecord
    {
        $this->fakeApi([1 => [$this->page(9, $title, $categories, $content)]]);
        $provider = app(GlassMoonProvider::class);

        return $provider->parse($provider->download([...$provider->pages()][0]));
    }

    private function spoiler(string $heading, string $content): string
    {
        return "<div class=\"su-spoiler\"><div class=\"su-spoiler-title\"><span class=\"su-spoiler-icon\"></span>{$heading}</div><div class=\"su-spoiler-content\">{$content}</div></div>";
    }

    private function technical(string $content): string
    {
        return $this->spoiler('ТЕХНІЧНА ІНФОРМАЦІЯ', '<p>1080p</p><p>Контейнер: mkv</p>' . $content);
    }
}
