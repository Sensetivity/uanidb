<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\UkrainianData\Dto\PageRef;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Providers\AniTubeProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AniTubeProviderTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool, bool}>
     */
    public static function availability(): array
    {
        return [
            'both' => ['D+S', '', true, true],
            'dub only' => ['DUB', '', true, false],
            'subtitles only' => ['SUB', '', false, true],
            'the release list wins over an outdated badge' => ['DUB', 'Додано 54 ОЗВ (QTV) / 70 СУБ (Джек)', true, true],
        ];
    }

    public function test_a_listing_without_cards_is_an_error(): void
    {
        $this->fakeSite(['https://anitube.in.ua/anime/' => '<html>Checking your browser</html>']);

        $this->expectException(SourceRequestException::class);

        iterator_to_array(app(AniTubeProvider::class)->pages(), false);
    }

    public function test_a_page_becomes_a_record(): void
    {
        $record = $this->parse(
            $this->card(1, added: 'Додано 12 СУБ 12 ОЗВ (Рідний Голос) / 9 СУБ 6 ОЗВ (Inari) / 3 СУБ (Окремий)', badge: 'D+S'),
            $this->page('Тестова назва (2 сезон)', 'Тестова назва (2 сезон) / Test Name 2nd Season', meta: 'ТБ-серіал · 2026 · 12 з 12 сер.'),
        );

        $this->assertSame(['anitube-1', 'https://anitube.in.ua/1-nazva.html'], [$record->id, $record->url]);
        $this->assertSame([['Тестова назва'], ['Test Name 2nd Season'], 2026, [2]], [$record->titlesUk, $record->titlesOriginal, $record->yearFrom, $record->seasons]);
        $this->assertSame([11, 12], [$record->episodesAvailable, $record->episodesTotal]);
        $this->assertSame(AnimeTypeEnum::TV, $record->type);
        $this->assertSame("Перший абзац.\nДругий абзац.", $record->description);
        $this->assertSame(
            [['Рідний Голос', ['Ейдж', 'Lea'], 12], ['InariDuB', ['Котик'], 6]],
            array_map(static fn ($track): array => [$track->team, $track->members, $track->episodesCount], $record->audio),
        );
        $this->assertSame(
            [['Рідний Голос', 12], ['InariDuB', 9], ['Окремий', 3]],
            array_map(static fn ($track): array => [$track->team, $track->episodesCount], $record->subtitles),
        );
        $this->assertSame(['Перша', 'Другий'], $record->translators);
    }

    public function test_a_page_opened_directly_uses_its_own_badge(): void
    {
        $this->fakeSite(['https://anitube.in.ua/1-nazva.html' => $this->page('Назва', 'Назва / Name', meta: 'ONA · 2026', badge: 'dub')]);
        $provider = app(AniTubeProvider::class);

        $record = $provider->parse($provider->download($provider->reference('https://anitube.in.ua/1-nazva.html')));

        $this->assertSame([true, false], [$record->hasUkrainianDub, $record->hasUkrainianSubtitles]);
        $this->assertSame(AnimeTypeEnum::ONA, $record->type);
    }

    public function test_free_text_in_the_release_line_is_ignored(): void
    {
        $record = $this->parse($this->card(1, added: 'Додано СПЕШЛИ', badge: 'SUB'), $this->page('Назва', 'Назва / Name', teams: ''));

        $this->assertSame([], $record->subtitles);
        $this->assertTrue($record->hasUkrainianSubtitles);
    }

    public function test_teams_without_an_episode_count_are_kept(): void
    {
        $record = $this->parse($this->card(1, added: 'Перегляд СУБ (Doctor Os) / СУБ ОЗВ (VRdub) / 5 СУБ (Субтитри)', badge: 'D+S'), $this->page('Назва', 'Назва / Name', teams: ''));

        $this->assertSame([['VRdub', null]], array_map(static fn ($track): array => [$track->team, $track->episodesCount], $record->audio));
        $this->assertSame([['Doctor Os', null], ['VRdub', null], [null, 5]], array_map(static fn ($track): array => [$track->team, $track->episodesCount], $record->subtitles));
    }

    #[DataProvider('availability')]
    public function test_the_badge_shows_what_is_available(string $badge, string $added, bool $dub, bool $subtitles): void
    {
        $record = $this->parse($this->card(1, added: $added, badge: $badge), $this->page('Назва', 'Назва / Name', teams: ''));

        $this->assertSame([$dub, $subtitles], [$record->hasUkrainianDub, $record->hasUkrainianSubtitles]);
    }

    public function test_the_listing_covers_every_page_without_repeating_moved_cards(): void
    {
        $navigation = '<a href="https://anitube.in.ua/anime/page/2/">2</a><a href="https://anitube.in.ua/anime/page/3/">3</a>';
        $this->fakeSite([
            'https://anitube.in.ua/anime/' => $this->card(1) . $this->card(2) . $navigation,
            'https://anitube.in.ua/anime/page/2/' => $this->card(2) . $this->card(3) . $navigation,
            'https://anitube.in.ua/anime/page/3/' => $this->card(4) . $navigation,
        ]);

        $references = [...app(AniTubeProvider::class)->pages()];

        $this->assertSame(['anitube-1', 'anitube-2', 'anitube-3', 'anitube-4'], array_map(static fn (PageRef $reference): string => $reference->id, $references));
        $this->assertSame('https://anitube.in.ua/1-nazva.html', $references[0]->url);
    }

    public function test_the_site_search_is_not_used(): void
    {
        $this->assertNull(app(AniTubeProvider::class)->search('Назва'));
    }

    public function test_the_version_follows_releases_and_ignores_ratings(): void
    {
        $original = $this->reference($this->card(1, added: 'Додано 1 ОЗВ (Команда)', rating: '8.2', comments: 1));

        $this->assertSame($original->version, $this->reference($this->card(1, added: 'Додано 1 ОЗВ (Команда)', rating: '9.9', comments: 50))->version);
        $this->assertNotSame($original->version, $this->reference($this->card(1, added: 'Додано 2 ОЗВ (Команда)', rating: '8.2', comments: 1))->version);
    }

    public function test_voices_without_a_team_list_are_kept(): void
    {
        $credits = '<a href="https://anitube.in.ua/xfsearch/voiced/1/">Ейдж</a>, <a href="https://anitube.in.ua/xfsearch/voiced/2/">Lea</a><hr><a href="https://anitube.in.ua/xfsearch/translation/3/">Legat</a>';

        $single = $this->parse($this->card(1, added: 'Додано 11 ОЗВ (Команда)'), $this->page('Назва', 'Назва / Name', teams: $credits));
        $unknown = $this->parse($this->card(1, added: ''), $this->page('Назва', 'Назва / Name', teams: $credits));

        $this->assertSame([['Команда', ['Ейдж', 'Lea'], 11]], array_map(static fn ($track): array => [$track->team, $track->members, $track->episodesCount], $single->audio));
        $this->assertSame([[null, ['Ейдж', 'Lea'], null]], array_map(static fn ($track): array => [$track->team, $track->members, $track->episodesCount], $unknown->audio));
        $this->assertContains('Legat', $unknown->translators);
    }

    public function test_without_any_badge_subtitles_are_unknown(): void
    {
        $this->fakeSite(['https://anitube.in.ua/1-nazva.html' => $this->page('Назва', 'Назва / Name')]);
        $provider = app(AniTubeProvider::class);

        $record = $provider->parse($provider->download($provider->reference('https://anitube.in.ua/1-nazva.html')));

        $this->assertTrue($record->hasUkrainianDub);
        $this->assertNull($record->hasUkrainianSubtitles);
    }

    private function card(int $id, string $added = 'Додано 1 ОЗВ (Команда)', string $badge = 'DUB', string $rating = '8', int $comments = 0): string
    {
        $class = ['D+S' => 'dubsub', 'DUB' => 'ukr', 'SUB' => 'sub'][$badge];

        return "<article class=\"story\"><div class=\"box\"><div class=\"story_c\"><h2 itemprop=\"name\"><a href=\"https://anitube.in.ua/{$id}-nazva.html\">Назва {$id}</a></h2>"
            . "<div class=\"story_c_l\"><span class=\"story_date\"><sup>28</sup><sub>гру</sub></span><span class=\"story_link\"><a href=\"https://anitube.in.ua/{$id}-nazva.html\">{$added}</a></span></div>"
            . "<div class=\"story_c_r\"><div class=\"story_comm\"><span><sup>{$comments}</sup><sub>ком.</sub></span></div><a href=\"/f/x/\"><div class=\"{$class}\" style=\"float:right;\">{$badge}</div></a>"
            . "<div class=\"story_infa\"><dt>Серій:</dt> 12 з 12 (23 хв.)<hr></div><div class=\"story_c_rate\">{$rating}</div></div></div></div></article>";
    }

    /**
     * @param array<string, string> $pages
     */
    private function fakeSite(array $pages): void
    {
        Sleep::fake();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(array_map(static fn (string $html) => Http::response($html), $pages));
    }

    private function page(string $heading, string $full, ?string $meta = null, ?string $badge = null, ?string $teams = null): string
    {
        $teams ??= '<span class="team_list"><b>Рідний Голос: </b><a class="teams" href="/xfsearch/voiced/1/">Ейдж</a><a class="teams" href="/xfsearch/voiced/2/">Lea</a></span>'
            . '<span class="team_list"><b><a href="/tags/InariDuB/">InariDuB</a>: </b><a class="teams" href="/xfsearch/voiced/3/">Котик</a></span>';
        $badgeHtml = $badge ? "<span class=\"afc-v {$badge}\" data-tip=\"x\">x</span>" : '';

        return "<html><body><h1 class=\"ft-title\" id-mal=\"\"> {$heading} </h1>"
            . '<div class="story_c_r" style="float: right"><h3>Переглянути трейлер</h3></div>'
            . '<div class="story_c_r"><strong>Рік виходу аніме:</strong> <a href="/xfsearch/year/2026/">2026</a><hr><strong>Серій:</strong>  11 з 12 (22 хв.)<hr>'
            . '<strong>Перекладали:</strong><br><span class="teams"><a title="Команда" class="teams" href="/xfsearch/translation/1/">Перша</a></span><span class="teams"><a class="teams" href="/xfsearch/translation/2/">Другий</a></span>'
            . "<hr><strong>Ролі озвучували:</strong><br>{$teams}<div class=\"story_c_text\"><h2>Дивитися онлайн</h2><div class=\"my-text\">Перший абзац.<br>Другий абзац.</div><div class=\"showsh\">Приємного перегляду</div></div></div>"
            . '<div class="afc afc--main"><div class="afc-meta">Фільм · 2020</div><span class="afc-v sub">SUB</span></div>'
            . ($meta ? "<div class=\"afc afc--main afc--cur\"><div class=\"afc-head\">{$badgeHtml}</div><div class=\"afc-meta\">{$meta}</div></div>" : '')
            . "<a href=\"https://pinterest.com/pin/create/button/?url=https://anitube.in.ua/1-nazva.html&amp;description={$full}\" class=\"social-link pinterest-link popup\">P</a></body></html>";
    }

    private function parse(string $card, string $page): SourceRecord
    {
        $this->fakeSite(['https://anitube.in.ua/anime/' => $card, 'https://anitube.in.ua/1-nazva.html' => $page]);
        $provider = app(AniTubeProvider::class);

        return $provider->parse($provider->download([...$provider->pages()][0]));
    }

    private function reference(string $card): PageRef
    {
        $this->fakeSite(['https://anitube.in.ua/anime/' => $card]);
        $reference = [...app(AniTubeProvider::class)->pages()][0];
        $this->assertSame(UkDataSourceEnum::AniTube, $reference->source);

        return $reference;
    }
}
