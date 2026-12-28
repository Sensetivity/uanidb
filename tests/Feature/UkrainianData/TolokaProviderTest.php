<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\PageRef;
use App\Domain\UkrainianData\Dto\RawPage;
use App\Domain\UkrainianData\Dto\RecordWarning;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Providers\TolokaProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TolokaProviderTest extends TestCase
{
    private const AUDIO = '<b>Аудіо # 1:</b><br /><span>мова:</span> українська<br /><span>переклад:</span> двоголосий закадровий<br /><span>кодек:</span> AAC 2.0<br /><b>Аудіо # 2:</b><br />мова: японська<br />переклад: оригінал<br />';
    private const LOGIN_FORM = '<html><form name="login" action="login.php"><input name="username"><input type="password" name="password"></form></html>';
    private const SUBTITLES = '<b>Субтитри:</b><br />мова: українська<br />тип: програмні (м\'які)<br />формат: *.ass ';

    public function test_a_description_line_may_start_with_a_label_word(): void
    {
        $record = $this->parse('Назва / Name (2026)', '<b>Сюжет:</b> Перший рядок.<br />Рік 2045.<br />Рікардо каже: так.<br /><b>Тривалість 1 серії:</b> 24 хв<br />' . self::AUDIO);

        $this->assertSame("Перший рядок.\nРік 2045.\nРікардо каже: так.", $record->description);
    }

    public function test_a_listing_without_topics_is_an_error(): void
    {
        $this->fakeSite(['https://toloka.to/f127' => '<html>Checking your browser</html>']);

        $this->expectException(SourceRequestException::class);

        iterator_to_array(app(TolokaProvider::class)->pages(), false);
    }

    public function test_a_long_run_may_sign_in_again(): void
    {
        $this->credentials();
        Sleep::fake();
        Http::preventStrayRequests();
        $topic = $this->topic('Назва / Name', 'Текст');
        Http::fake([
            'toloka.to/login.php' => Http::response('ok'),
            'toloka.to/t7' => Http::sequence()->push(self::LOGIN_FORM)->push($topic)->push($topic)->push(self::LOGIN_FORM)->push($topic),
        ]);
        $provider = app(TolokaProvider::class);

        foreach (range(1, 3) as $ignored) {
            $provider->download($provider->reference('7'));
        }

        Http::assertSentCount(7);
    }

    public function test_a_rejected_login_stops_without_showing_the_password(): void
    {
        $this->credentials();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['toloka.to/*' => Http::response(self::LOGIN_FORM)]);

        try {
            app(TolokaProvider::class)->download(app(TolokaProvider::class)->reference('7'));
            $this->fail('A rejected login must stop the source.');
        } catch (SourceBlockedException $exception) {
            $this->assertStringNotContainsString('secret-password', (string) $exception);
        }

        Http::assertSentCount(3);
    }

    public function test_a_release_hidden_in_a_spoiler_is_read(): void
    {
        $record = $this->parse('Назва (Сезон 2) / Name (Season 2) (2022) WEB-DL', '<b>Жанр:</b> драма<br />' . $this->spoiler('Назва (Частина 1)', '<b>Сюжет:</b> Опис частини<br />'
            . $this->spoiler('Перелік епізодів', 'Епізод 01 (367) - Перша<br />Епізод 02 (368) - Друга') . '<b>Якість:</b> WEB-DL<br />' . self::AUDIO));

        $this->assertSame('Опис частини', $record->description);
        $this->assertSame([[2, 1, 'Перша'], [2, 2, 'Друга']], $this->episodes($record));
        $this->assertTrue($record->hasUkrainianDub);
        $this->assertSame([], $this->codes($record, 'review'));
    }

    public function test_a_series_without_a_season_number_has_no_type(): void
    {
        $record = $this->parse('Назва / Name (1-6 з 6) (1994) DVDRip', '<b>Тривалість:</b> 1 серія: ~ 30:00 (цілком серій: 6)<br />' . self::AUDIO);

        $this->assertNull($record->type);
        $this->assertSame([6, 6], [$record->episodesAvailable, $record->episodesTotal]);
    }

    public function test_a_single_running_time_means_a_movie_without_an_episode_warning(): void
    {
        $record = $this->parse('Назва / Name (2025) BDRip', '<b>Сюжет:</b> Текст<br /><b>Тривалість:</b> 01:25:46<br />' . self::AUDIO);

        $this->assertSame(AnimeTypeEnum::MOVIE, $record->type);
        $this->assertSame([], $record->episodes);
        $this->assertSame([], $this->codes($record));
    }

    public function test_a_topic_becomes_a_record(): void
    {
        $record = $this->parse(
            'Тестова назва (Сезон 1; серії 01-02 з 12) / Test Name (Season 1) (2026) WEB-DL 1080p Ukr/Jap | Sub Ukr',
            '<b>Жанр:</b> драма<br /><a href="https://www.imdb.com/title/tt0000001/?ref_=x"></a><a href="https://anidb.net/anime/22"></a><a href="https://myanimelist.net/anime/33/Test"></a><br />'
            . '<b>Сюжет:</b> <div><i>Перший абзац.<br />Другий: абзац.</i></div><br />'
            . '<b>Тривалість:</b> 1 серія: 24 хв (цілком серій: 12) ' . $this->spoiler('Перелік серій', '01. Початок<br />02. Кінець: частина 1<br />03.<br />')
            . '<b>Якість:</b> WEB-DL<br /><b>Відео:</b><br />кодек: HEVC<br />' . self::AUDIO . self::SUBTITLES
            . $this->spoiler('Інші релізи', '<a href="https://myanimelist.net/anime/99">інше</a>') . '<br />Переклад: Перша, Друга<br />Озвучення: Голос А, Голос Б',
        );

        $this->assertSame(['toloka-7', 'https://toloka.to/t7', 'f127'], [$record->id, $record->url, $record->section]);
        $this->assertSame([33, 22, 'tt0000001'], [$record->malId, $record->anidbId, $record->imdbId]);
        $this->assertSame([['Тестова назва'], ['Test Name'], 2026, [1]], [$record->titlesUk, $record->titlesOriginal, $record->yearFrom, $record->seasons]);
        $this->assertSame(AnimeTypeEnum::TV, $record->type);
        $this->assertSame("Перший абзац.\nДругий: абзац.", $record->description);
        $this->assertSame([2, 12], [$record->episodesAvailable, $record->episodesTotal]);
        $this->assertSame([[1, 1, 'Початок'], [1, 2, 'Кінець: частина 1']], $this->episodes($record));
        $this->assertSame(['uk', 'two_voice', 'двоголосий закадровий', null, ['Голос А', 'Голос Б'], null], array_values($record->audio[0]->toArray()));
        $this->assertSame(['ja', 'original'], [$record->audio[1]->language, $record->audio[1]->type?->value]);
        $this->assertSame([['language' => 'uk', 'kind' => null, 'format' => 'ass', 'team' => null, 'episodes_count' => null]], array_map(static fn ($track): array => $track->toArray(), $record->subtitles));
        $this->assertSame(['Перша', 'Друга'], $record->translators);
        $this->assertTrue($record->hasUkrainianDub);
        $this->assertTrue($record->hasUkrainianSubtitles);
        $this->assertSame([], $record->warnings);
    }

    public function test_a_topic_without_technical_data_leaves_availability_unknown(): void
    {
        $record = $this->parse('Назва / Name (2026) WEB-DL', '<b>Сюжет:</b> Лише опис');

        $this->assertNull($record->hasUkrainianDub);
        $this->assertNull($record->hasUkrainianSubtitles);
        $this->assertSame('Лише опис', $record->description);
    }

    public function test_an_unknown_track_language_leaves_availability_unknown(): void
    {
        $record = $this->parse('Назва / Name (2026)', 'Аудіо:<br />кодек: AAC<br />Субтитри:<br />формат: *.ass');

        $this->assertNull($record->hasUkrainianDub);
        $this->assertNull($record->hasUkrainianSubtitles);
    }

    public function test_capitalised_keys_and_short_language_codes_are_read(): void
    {
        $capitalised = $this->parse('Назва / Name (2026)', 'Аудіо:<br />Мова: українська<br />Переклад: багатоголосий закадровий<br />Субтитри:<br />Мова: українська<br />Переклад: Legat');
        $short = $this->parse('Назва / Name (2026)', 'Аудіо 1: AC3 5.1 (Ukr)<br />Аудіо 2: AAC (Jap)');

        $this->assertSame([true, true, 'multi_voice', ['Legat']], [$capitalised->hasUkrainianDub, $capitalised->hasUkrainianSubtitles, $capitalised->audio[0]->type?->value, $capitalised->translators]);
        $this->assertSame([true, 'uk', 'ja'], [$short->hasUkrainianDub, $short->audio[0]->language, $short->audio[1]->language]);
    }

    public function test_different_mal_ids_are_left_for_a_review(): void
    {
        $record = $this->parse('Назва / Name (2026) WEB-DL', self::AUDIO . '<a href="https://myanimelist.net/anime/1">1</a> <a href="https://myanimelist.net/anime/2/X">2</a> <a href="https://myanimelist.net/anime/2">2</a>');

        $this->assertNull($record->malId);
        $this->assertContains('multiple_mal_ids', $this->codes($record, 'review'));
        $this->assertStringContainsString('1, 2', implode(' ', array_map(static fn (RecordWarning $warning): string => $warning->message, $record->warnings)));
    }

    public function test_episodes_of_several_seasons_without_headings_need_a_review(): void
    {
        $record = $this->parse('Назва (Сезон 1,2) / Name (Season 1,2) (2024) WEB-DL', $this->spoiler('Перелік серій', '1. Альфа<br />2. Бета'));

        $this->assertSame([[null, 1, 'Альфа'], [null, 2, 'Бета']], $this->episodes($record));
        $this->assertContains('episodes_not_split', $this->codes($record, 'review'));
    }

    public function test_it_signs_in_once_and_reuses_the_session(): void
    {
        $this->credentials();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake([
            'toloka.to/login.php' => Http::response('ok', 200, ['Set-Cookie' => 'toloka_sid=abc; path=/; domain=toloka.to']),
            'toloka.to/t7' => Http::sequence()->push(self::LOGIN_FORM)->push($this->topic('Назва / Name', 'Текст'))->push($this->topic('Назва / Name', 'Текст')),
        ]);

        $reference = app(TolokaProvider::class)->reference('https://toloka.to/t7');
        $page = app(TolokaProvider::class)->download($reference);
        app(TolokaProvider::class)->download($reference);

        $this->assertStringContainsString('Назва / Name', $page->html);
        Http::assertSentCount(4);
        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST' && $request['username'] === 'tester' && $request['password'] === 'secret-password');
        Http::assertSent(static fn (Request $request): bool => $request->method() === 'GET' && str_contains($request->header('Cookie')[0] ?? '', 'toloka_sid=abc'));
        $this->assertStringNotContainsString('abc', (string) json_encode(Cache::get(TolokaProvider::COOKIE_CACHE_KEY)));
    }

    public function test_japanese_audio_with_foreign_subtitles_means_no_ukrainian_data(): void
    {
        $record = $this->parse('Назва / Name (2026) WEB-DL', 'Аудіо:<br />мова: японська<br />переклад: оригінал<br />Субтитри:<br />мова: англійська<br />тип: програмні<br />');

        $this->assertFalse($record->hasUkrainianDub);
        $this->assertFalse($record->hasUkrainianSubtitles);
    }

    public function test_listed_seasons_that_do_not_fit_the_title_need_a_review(): void
    {
        $record = $this->parse('Назва (Сезон 2) / Name (Season 2) (2026)', $this->spoiler('Перелік серій (Сезон 1)', '1. Альфа'));

        $this->assertSame([[1, 1, 'Альфа']], $this->episodes($record));
        $this->assertContains('season_mismatch', $this->codes($record, 'review'));
    }

    public function test_missing_credentials_are_explained(): void
    {
        config(['services.ukrainian_data.toloka' => ['username' => null, 'password' => null]]);
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['toloka.to/*' => Http::response(self::LOGIN_FORM)]);

        $this->expectException(SourceBlockedException::class);
        $this->expectExceptionMessage('TOLOKA_USERNAME');

        app(TolokaProvider::class)->download(app(TolokaProvider::class)->reference('toloka-7'));
    }

    public function test_nested_season_spoilers_split_the_episodes(): void
    {
        $record = $this->parse('Назва (Сезон 1, Сезон 2) / Name (Season 1,2) (2024-2026) WEB-DL', self::AUDIO . $this->spoiler(
            'Перелік серій',
            $this->spoiler('Сезон 1', '01. Альфа<br />02. Бета') . $this->spoiler('Сезон 2', '01. Гамма'),
        ));

        $this->assertSame([[1, 1, 'Альфа'], [1, 2, 'Бета'], [2, 1, 'Гамма']], $this->episodes($record));
        $this->assertSame([], $this->codes($record, 'review'));
    }

    public function test_notes_next_to_a_language_do_not_add_tracks(): void
    {
        $record = $this->parse('Назва / Name (2026)', 'Аудіо:<br />мова: українська (Аніме Клуб)<br />Субтитри:<br />мова: українська (переклад з англійської)');

        $this->assertSame([['uk'], ['uk']], [array_column($record->toArray()['audio'], 'language'), array_column($record->toArray()['subtitles'], 'language')]);
    }

    public function test_only_named_episodes_are_read(): void
    {
        $record = $this->parse('Назва (Сезон 4) / Name (Season 4) (2026) WEB-DL', $this->spoiler(
            'Перелік серій',
            'Серія 73 - Новий день<br />74. 26 серпня<br />75 серія: Дощ<br />76.<br />1-12<br />12 серій озвучено',
        ));

        $this->assertSame([[4, 73, 'Новий день'], [4, 74, '26 серпня'], [4, 75, 'Дощ']], $this->episodes($record));
    }

    #[TestWith(['Ролі озвучили: Перша, Другий'])]
    #[TestWith(['Ролі дублювали: Перша, Другий'])]
    #[TestWith(['Текст читали: Перша, Другий'])]
    public function test_past_tense_credits_name_the_ukrainian_voices(string $credits): void
    {
        $record = $this->parse('Назва / Name (2026)', '<b>Ролі озвучують:</b> Японська Акторка<br />' . $credits . '<br />' . self::AUDIO);

        $this->assertSame(['Перша', 'Другий'], $record->audio[0]->members);
    }

    public function test_search_uses_the_tracker_and_keeps_the_section(): void
    {
        $this->fakeSite(['https://toloka.to/tracker.php*' => '<table><tr class="prow1"><td><a class="gen" href="tracker.php?f=194">Аніме</a></td><td class="topictitle genmed"><a class="genmed" href="t55"><b>Назва / Name (2026)</b></a></td></tr></table>']);

        $references = [...app(TolokaProvider::class)->search('Lucky Star') ?? []];

        $this->assertSame([['toloka-55', 'https://toloka.to/t55', 'f194']], array_map(static fn (PageRef $reference): array => [$reference->id, $reference->url, $reference->section], $references));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'nm=Lucky%20Star') && str_contains(urldecode($request->url()), '=127') && str_contains(urldecode($request->url()), '=194'));
    }

    public function test_season_headings_inside_one_list_split_the_episodes(): void
    {
        $record = $this->parse('Назва (Сезон 1, 2) / Name (2024) WEB-DL', $this->spoiler('Перелік серій', 'Сезон 1<br />1. Альфа<br />Сезон 2:<br />1. Гамма'));

        $this->assertSame([[1, 1, 'Альфа'], [2, 1, 'Гамма']], $this->episodes($record));
    }

    public function test_several_releases_with_clashing_episode_numbers_need_a_review(): void
    {
        $release = fn (string $episode): string => $this->spoiler('Частина', '<b>Сюжет:</b> Опис<br />' . $this->spoiler('Перелік епізодів', "1. {$episode}") . self::AUDIO);
        $record = $this->parse('Назва (Сезон 2) / Name (Season 2) (2022) WEB-DL', $release('Перша') . $release('Інша'));

        $this->assertSame([], $record->episodes);
        $this->assertSame(['several_releases'], $this->codes($record, 'review'));
    }

    public function test_several_ukrainian_tracks_keep_their_teams(): void
    {
        $record = $this->parse('Назва / Name (2025) BDRip', '<b>Сюжет:</b> Текст<br /><b>Тривалість:</b> 01:25:46<br />'
            . 'Аудіо # 1:<br />мова: українська<br />переклад: аматорський дубльований | Команда Один<br />'
            . 'Аудіо # 2:<br />мова: українська<br />переклад: багатоголосний закадровий | Команда Два<br />');

        $this->assertSame(
            [['dubbed', 'аматорський дубльований', 'Команда Один'], ['multi_voice', 'багатоголосний закадровий', 'Команда Два']],
            array_map(static fn ($track): array => [$track->type?->value, $track->typeText, $track->team], $record->audio),
        );
        $this->assertFalse($record->hasUkrainianSubtitles);
    }

    public function test_signs_alone_are_not_ukrainian_subtitles(): void
    {
        $record = $this->parse('Назва / Name (2026) WEB-DL', self::AUDIO . '<b>Субтитри (тільки написи):</b><br />мова: українська<br /><b>Написи:</b><br />мова: українська | Команда<br />формат: *.ass<br />');

        $this->assertSame(['signs', 'signs'], array_map(static fn ($track): ?string => $track->kind?->value, $record->subtitles));
        $this->assertSame('Команда', $record->subtitles[1]->team);
        $this->assertFalse($record->hasUkrainianSubtitles);
    }

    public function test_the_listing_covers_every_page_of_both_sections(): void
    {
        $this->fakeSite([
            'https://toloka.to/f127' => $this->listing(['t1' => 'Перша / One (2026)'], ['f127-90', 'f127-180']),
            'https://toloka.to/f127-90' => $this->listing(['t2' => 'Друга / Two (2026)'], ['f127-180']),
            'https://toloka.to/f127-180' => $this->listing(['t3' => 'Третя / Three (2026)'], ['f127-90']),
            'https://toloka.to/f194' => $this->listing(['t4' => 'Четверта / Four (2026)'], []),
        ]);

        $references = [...app(TolokaProvider::class)->pages()];

        $this->assertSame(
            [['toloka-1', 'f127'], ['toloka-2', 'f127'], ['toloka-3', 'f127'], ['toloka-4', 'f194']],
            array_map(static fn (PageRef $reference): array => [$reference->id, $reference->section], $references),
        );
        $this->assertSame('Перша / One (2026)', $references[0]->version);
    }

    /**
     * @return list<string>
     */
    private function codes(SourceRecord $record, ?string $level = null): array
    {
        $warnings = array_filter($record->warnings, static fn (RecordWarning $warning): bool => $level === null || $warning->level->value === $level);

        return array_values(array_map(static fn (RecordWarning $warning): string => $warning->code, $warnings));
    }

    private function credentials(): void
    {
        config(['services.ukrainian_data.toloka' => ['username' => 'tester', 'password' => 'secret-password']]);
    }

    /**
     * @return list<array{int|null, int, string}>
     */
    private function episodes(SourceRecord $record): array
    {
        return array_map(static fn ($episode): array => [$episode->season, $episode->number, $episode->title], $record->episodes);
    }

    /**
     * @param array<string, string> $pages
     */
    private function fakeSite(array $pages): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(array_map(static fn (string $html) => Http::response($html), $pages));
    }

    /**
     * @param array<string, string> $topics
     * @param list<string> $links
     */
    private function listing(array $topics, array $links): string
    {
        $rows = '';

        foreach ($topics as $id => $title) {
            $rows .= "<tr><td><span class=\"topictitle\"><a href=\"{$id}\" class=\"topictitle\">{$title}</a></span></td><td><a href=\"{$id}#99\">останнє</a></td></tr>";
        }

        return "<table>{$rows}</table><span class=\"navigation\">" . implode('', array_map(static fn (string $link): string => "<a href=\"{$link}\">стор.</a>", $links)) . '</span>';
    }

    private function parse(string $title, string $post): SourceRecord
    {
        return app(TolokaProvider::class)->parse(new RawPage(
            'toloka-7',
            UkDataSourceEnum::Toloka,
            'https://toloka.to/t7',
            'f127',
            null,
            null,
            $this->topic($title, $post),
            '2026-12-28T00:00:00+00:00',
        ));
    }

    private function spoiler(string $heading, string $content): string
    {
        return "<div class=\"spoiler-wrap\">\t<div class=\"spoiler-head folded clickable\">{$heading}</div>\t<div class=\"spoiler-body\">{$content} \t<div class=\"clear\"></div>\t</div></div>";
    }

    private function topic(string $title, string $post): string
    {
        return "<html><body><h1><a class=\"maintitle\" href=\"/t7\">{$title}</a></h1><table><tr><td><div><span class=\"postbody\"><div align=\"center\">{$title}</div><br />\n{$post}</span></div></td></tr></table>"
            . '<span class="postbody"><b>Сюжет:</b> Коментар читача<br />мова: українська</span></body></html>';
    }
}
