<?php

namespace App\Services\UkrainianData\Providers;

use App\Contracts\Services\UkrainianData\SourceProvider;
use App\Enums\AnimeTypeEnum;
use App\Enums\DataWarningLevelEnum;
use App\Enums\DubTypeEnum;
use App\Enums\SubtitleKindEnum;
use App\Enums\UkDataSourceEnum;
use App\Services\UkrainianData\Dto\AudioTrack;
use App\Services\UkrainianData\Dto\EpisodeTitle;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Dto\ParsedTitle;
use App\Services\UkrainianData\Dto\RawPage;
use App\Services\UkrainianData\Dto\RecordWarning;
use App\Services\UkrainianData\Dto\SourceRecord;
use App\Services\UkrainianData\Dto\SubtitleTrack;
use App\Services\UkrainianData\Exceptions\SourceBlockedException;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\Support\EpisodeListParser;
use App\Services\UkrainianData\Support\HtmlText;
use App\Services\UkrainianData\Support\NameList;
use App\Services\UkrainianData\Support\SourceHttpClient;
use App\Services\UkrainianData\Support\TextNormalizer;
use App\Services\UkrainianData\Support\TitleParser;
use Closure;
use Dom\Element;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Topics of the anime sections on toloka.to (Hurtom).
 */
class TolokaProvider implements SourceProvider
{
    public const COOKIE_CACHE_KEY = 'uk-data:toloka:cookies';
    private const BASE_URL = 'https://toloka.to';
    private const BLOCK_KEYS = '/^(мова|переклад|кодек|бітрейт|бітова глибина|тип|формат|частота\p{L}*|канали|розмір|автор)[^:]*:\s*(.*)$/iu';
    private const LABELS = '/^(?:(?:(?:рік|дата|ролі|робота|відео|увага)(?!\p{L})|тривалість|якість|контейнер|аудіо|звукова доріжка|субтитри|написи|доступні серії|кількість|постер|переклад|озвуч|актор|режисер|автор|кінокомпанія|кіностудія|студія|жанр|країна|джерело|перелік|скріншот|приміт|реліз|особиста оцінка|відеоріп)[^\s:]*(?:\s+[^\s:]+){0,4}\s*:|(?:аудіо|відео|субтитри|написи|скріншоти?|якість|тривалість|перелік серій)$)/iu';
    private const LANGUAGES = ['україн|укр|ukr' => 'uk', 'япон|jap|jpn' => 'ja', 'англ|eng' => 'en', 'кита' => 'zh', 'коре|kor' => 'ko', 'рос' => 'ru', 'поль' => 'pl', 'нім' => 'de', 'франц' => 'fr'];
    private const SECTIONS = ['f127', 'f194'];
    private const TOPICS_PER_PAGE = 90;

    private bool $signedIn = false;

    public function __construct(
        private readonly SourceHttpClient $client,
        private readonly TitleParser $titleParser,
    ) {
        $this->restoreSession();
    }

    public function download(PageRef $reference): RawPage
    {
        $document = HtmlText::document($this->fetch($reference->url));
        $title = $document->querySelector('a.maintitle');
        $post = $document->querySelector('span.postbody');

        if (! $title || ! $post) {
            throw new SourceRequestException("No topic on the page: {$reference->url}");
        }

        return RawPage::fromReference($reference, "<h1>{$title->outerHTML}</h1>\n{$post->outerHTML}");
    }

    public function pages(): iterable
    {
        foreach (self::SECTIONS as $section) {
            $lastOffset = 0;

            for ($offset = 0; $offset <= $lastOffset; $offset += self::TOPICS_PER_PAGE) {
                $document = HtmlText::document($this->fetch(self::BASE_URL . "/{$section}" . ($offset ? "-{$offset}" : '')));

                foreach (HtmlText::links($document) as $link) {
                    if (preg_match("/^\/?{$section}-(\d+)$/", $link, $match)) {
                        $lastOffset = max($lastOffset, (int) $match[1]);
                    }
                }

                $topics = $document->querySelectorAll('a.topictitle');

                if ($topics->length === 0) {
                    throw new SourceRequestException("No topics in the listing {$section} at {$offset}");
                }

                foreach ($topics as $link) {
                    yield from $this->topicReference($link, $section);
                }
            }
        }
    }

    public function parse(RawPage $page): SourceRecord
    {
        $document = HtmlText::document($page->html);
        $title = $this->titleParser->parse(HtmlText::text($document->querySelector('a.maintitle')) ?? '');
        $post = $document->querySelector('span.postbody');
        $spoilers = $post ? $this->detachSpoilers($post) : [];
        $lines = $post ? HtmlText::lines($post) : [];
        $links = $post ? HtmlText::links($post) : [];
        $releases = $this->description($lines) === null && $this->tracks($lines)[0] === [] ? $this->hiddenReleases($spoilers) : [];

        foreach ($releases as $release) {
            array_push($spoilers, ...$this->detachSpoilers($release));
            array_push($lines, ...HtmlText::lines($release));
            array_push($links, ...HtmlText::links($release));
        }

        $warnings = [];
        $episodes = $this->episodes($spoilers, count($title->seasons) === 1 ? $title->seasons[0] : null);
        [$isSeries, $isSingle, $durationTotal] = $this->duration($lines);
        [$audio, $subtitles, $translators] = $this->tracks($lines);
        $malIds = $this->identifiers($links, '#myanimelist\.net/anime(?:/|\.php\?id=)(\d+)#');
        $anidbIds = $this->identifiers($links, '#anidb\.net/(?:anime/|a|perl-bin/animedb\.pl\?show=anime&aid=)(\d+)#');
        $imdbIds = $this->identifiers($links, '#imdb\.com/title/(tt\d+)#');
        $description = $this->description($lines);
        $type = $title->type ?? ($isSingle && ! $isSeries && ($title->episodesTotal ?? 1) === 1 ? AnimeTypeEnum::MOVIE : null);

        if (count($malIds) > 1) {
            $warnings[] = new RecordWarning('multiple_mal_ids', DataWarningLevelEnum::Review, 'На сторінці кілька різних MAL ID: ' . implode(', ', $malIds));
        }

        if (count($releases) > 1) {
            $warnings[] = new RecordWarning('several_releases', DataWarningLevelEnum::Review, 'На сторінці кілька релізів у спойлерах: ' . count($releases));
            $episodes = $this->hasClashingNumbers($episodes) ? [] : $episodes;
            $durationTotal = null;
        }

        if (count($title->seasons) > 1 && array_any($episodes, static fn (EpisodeTitle $episode): bool => $episode->season === null)) {
            $warnings[] = new RecordWarning('episodes_not_split', DataWarningLevelEnum::Review, 'Кілька сезонів, але перелік серій не поділено за сезонами');
        }

        $listedSeasons = array_unique(array_filter(array_map(static fn (EpisodeTitle $episode): ?int => $episode->season, $episodes)));

        if ($title->seasons !== [] && array_diff($listedSeasons, $title->seasons) !== []) {
            $warnings[] = new RecordWarning('season_mismatch', DataWarningLevelEnum::Review, 'Сезони в переліку серій не збігаються з назвою теми: ' . implode(', ', $listedSeasons));
        } elseif ($listedSeasons !== [] && array_diff($title->seasons, $listedSeasons) !== []) {
            $warnings[] = new RecordWarning('season_without_episodes', DataWarningLevelEnum::Info, 'Немає назв серій для сезонів: ' . implode(', ', array_diff($title->seasons, $listedSeasons)));
        }

        if ($episodes === [] && $type !== AnimeTypeEnum::MOVIE) {
            $warnings[] = new RecordWarning('no_episode_titles', DataWarningLevelEnum::Info, 'Немає назв серій');
        }

        if ($description === null) {
            $warnings[] = new RecordWarning('no_description', DataWarningLevelEnum::Info, 'Немає опису');
        }

        if ($title->titlesOriginal === []) {
            $warnings[] = new RecordWarning('no_original_title', DataWarningLevelEnum::Info, 'Немає оригінальної назви');
        }

        [$available, $total] = $this->episodeCounts($title, $durationTotal, count($episodes));

        return new SourceRecord(
            id: $page->id,
            source: $page->source,
            url: $page->url,
            section: $page->section,
            fetchedAt: $page->fetchedAt,
            malId: count($malIds) === 1 ? (int) $malIds[0] : null,
            anidbId: count($anidbIds) === 1 ? (int) $anidbIds[0] : null,
            imdbId: count($imdbIds) === 1 ? $imdbIds[0] : null,
            type: $type,
            titlesUk: $title->titlesUk,
            titlesOriginal: $title->titlesOriginal,
            yearFrom: $title->yearFrom,
            yearTo: $title->yearTo,
            seasons: $title->seasons,
            description: $description,
            episodesAvailable: $available,
            episodesTotal: $total,
            episodes: $episodes,
            hasUkrainianDub: $this->availability($audio, static fn (AudioTrack $track): bool => $track->isUkrainianDub()),
            hasUkrainianSubtitles: $audio !== [] && $subtitles === [] ? false : $this->availability($subtitles, static fn (SubtitleTrack $track): bool => $track->isUkrainianSubtitle()),
            audio: $audio,
            subtitles: $subtitles,
            translators: $translators,
            warnings: $warnings,
        );
    }

    public function reference(string $idOrUrl): PageRef
    {
        if (! preg_match('#^(?:toloka-|t|https?://toloka\.to/t)?(\d+)\b#', $idOrUrl, $match)) {
            throw new InvalidArgumentException("Not a Hurtom topic: {$idOrUrl}");
        }

        return new PageRef("toloka-{$match[1]}", $this->source(), self::BASE_URL . "/t{$match[1]}");
    }

    public function search(string $query): iterable
    {
        $sections = array_map(static fn (string $section): string => substr($section, 1), self::SECTIONS);
        $document = HtmlText::document($this->fetch(self::BASE_URL . '/tracker.php', ['nm' => $query, 'f' => $sections]));

        foreach ($document->querySelectorAll('td.topictitle a[href^="t"]') as $link) {
            $section = $link->closest('tr')?->querySelector('a[href*="tracker.php?f="]')?->getAttribute('href');

            yield from $this->topicReference($link, $section && preg_match('/f=(\d+)/', $section, $match) ? "f{$match[1]}" : null);
        }
    }

    public function source(): UkDataSourceEnum
    {
        return UkDataSourceEnum::Toloka;
    }

    /**
     * A track without a readable language may be Ukrainian, so it never proves that Ukrainian is missing.
     *
     * @template T of AudioTrack|SubtitleTrack
     *
     * @param list<T> $tracks
     * @param Closure(T): bool $isUkrainian
     */
    private function availability(array $tracks, Closure $isUkrainian): ?bool
    {
        if (array_any($tracks, $isUkrainian)) {
            return true;
        }

        return $tracks === [] || array_any($tracks, static fn (AudioTrack|SubtitleTrack $track): bool => $track->language === null) ? null : false;
    }

    /**
     * @param list<string> $lines
     */
    private function description(array $lines): ?string
    {
        $description = null;

        foreach ($lines as $line) {
            if ($description === null) {
                if (preg_match('/^(?:сюжет|опис|про аніме|про фільм)[^:]{0,30}:\s*(.*)$/iu', $line, $match)) {
                    $description = $match[1] === '' ? [] : [$match[1]];
                }

                continue;
            }

            if (preg_match(self::LABELS, $line)) {
                break;
            }

            $description[] = $line;
        }

        return $description ? implode("\n", $description) : null;
    }

    /**
     * Take the spoilers out of the post, so that technical reports do not mix with its text.
     *
     * @return list<array{heading: string, body: Element}>
     */
    private function detachSpoilers(Element $container): array
    {
        $spoilers = [];

        while ($spoiler = $container->querySelector('div.spoiler-wrap')) {
            $body = $spoiler->querySelector('div.spoiler-body');

            if ($body) {
                $spoilers[] = ['heading' => HtmlText::text($spoiler->querySelector('div.spoiler-head')) ?? '', 'body' => $body];
            }

            $spoiler->replaceWith($spoiler->ownerDocument?->createElement('br') ?? '');
        }

        return $spoilers;
    }

    /**
     * @param list<string> $lines
     *
     * @return array{bool, bool, int|null} Is a series, has one running time, number of episodes
     */
    private function duration(array $lines): array
    {
        foreach ($lines as $line) {
            if (! preg_match('/^тривалість[^:]*:\s*(.*)$/iu', $line, $match)) {
                continue;
            }

            $isSeries = preg_match('/сері[яїй]|епізод/iu', $match[1]) === 1;
            $total = preg_match('/(?:сері[йї]|епізодів)[^\d)]*(\d+)(?:\s*(?:з|із)\s*(\d+))?/iu', $match[1], $count) ? (int) ($count[2] ?? $count[1]) : null;

            return [$isSeries, ! $isSeries && preg_match('/\d/', $match[1]) === 1, $total];
        }

        return [false, false, null];
    }

    /**
     * @return array{int|null, int|null}
     */
    private function episodeCounts(ParsedTitle $title, ?int $durationTotal, int $listed): array
    {
        if ($title->episodesAvailable !== null) {
            return [$title->episodesAvailable, $title->episodesTotal ?? $durationTotal];
        }

        // A title without an episode range means that the release is complete.
        $total = $durationTotal === null ? null : max($durationTotal, $listed);

        return [$total ?? ($listed ?: null), $total];
    }

    /**
     * @param list<array{heading: string, body: Element}> $spoilers
     *
     * @return list<EpisodeTitle>
     */
    private function episodes(array $spoilers, ?int $season): array
    {
        $episodes = [];

        foreach ($spoilers as ['heading' => $heading, 'body' => $body]) {
            $isList = preg_match('/(?:перелік|список|назви)\s+(?:сері|епізод)|^(?:серії|епізоди)$/iu', $heading) === 1;
            $headingSeason = EpisodeListParser::season($heading) ?? ($isList ? TextNormalizer::seasonIn($heading) : null);

            if ($headingSeason === null && ! $isList) {
                continue;
            }

            $nested = $this->detachSpoilers($body);
            $episodes = [
                ...$episodes,
                ...EpisodeListParser::parse(HtmlText::lines($body), $headingSeason ?? $season),
                ...$this->episodes($nested, $headingSeason ?? $season),
            ];
        }

        return $episodes;
    }

    /**
     * @param array<string, mixed> $query
     */
    private function fetch(string $url, array $query = []): string
    {
        $html = $this->client->get($this->source(), $url, $query);

        if (! $this->isLoginForm($html)) {
            $this->signedIn = false;

            return $html;
        }

        if ($this->signedIn) {
            throw new SourceBlockedException('Hurtom asked to sign in again right after signing in');
        }

        $this->signIn();
        $html = $this->client->get($this->source(), $url, $query);

        if ($this->isLoginForm($html)) {
            throw new SourceBlockedException('Hurtom rejected TOLOKA_USERNAME or TOLOKA_PASSWORD');
        }

        $this->signedIn = true;
        Cache::put(self::COOKIE_CACHE_KEY, Crypt::encrypt($this->client->cookies()->toArray()), now()->addDays(7));

        return $html;
    }

    /**
     * @param list<EpisodeTitle> $episodes
     */
    private function hasClashingNumbers(array $episodes): bool
    {
        $numbers = array_map(static fn (EpisodeTitle $episode): string => "{$episode->season}:{$episode->number}", $episodes);

        return count($numbers) !== count(array_unique($numbers));
    }

    /**
     * Some topics put the whole description of each release into a spoiler.
     *
     * @param list<array{heading: string, body: Element}> $spoilers
     *
     * @return list<Element>
     */
    private function hiddenReleases(array $spoilers): array
    {
        $bodies = array_column($spoilers, 'body');

        return array_values(array_filter($bodies, static fn (Element $body): bool => preg_match('/(?:Сюжет|Опис)\s*:.*(?:Аудіо|Субтитри)/su', (string) $body->textContent) === 1));
    }

    /**
     * @param list<string> $links
     *
     * @return list<string>
     */
    private function identifiers(array $links, string $pattern): array
    {
        $identifiers = [];

        foreach ($links as $link) {
            if (preg_match($pattern, $link, $match)) {
                $identifiers[$match[1]] = $match[1];
            }
        }

        return array_map(strval(...), array_values($identifiers));
    }

    private function isLoginForm(string $html): bool
    {
        return str_contains($html, 'name="login"') && str_contains($html, 'name="password"');
    }

    /**
     * "Переклад: Legat" with a capital letter names a person, while "переклад: двоголосий" describes the track.
     */
    private function isTranslatorCredit(string $key, string $value): bool
    {
        return $key === 'Переклад' && DubTypeEnum::fromText($value) === null;
    }

    /**
     * @return list<string>
     */
    private function languages(string $text): array
    {
        // Notes in brackets and team names may mention other languages.
        $main = (string) preg_replace('/\([^)]*\)|\|.*$/u', ' ', $text);

        foreach ([$main, $text] as $source) {
            $languages = [];

            foreach (self::LANGUAGES as $part => $code) {
                if (preg_match("/(?<!\p{L})(?:{$part})/iu", $source, $match, PREG_OFFSET_CAPTURE)) {
                    $languages[$match[0][1]] = $code;
                }
            }

            if ($languages !== []) {
                ksort($languages);

                return array_values($languages);
            }
        }

        return [];
    }

    private function restoreSession(): void
    {
        $cookies = Cache::get(self::COOKIE_CACHE_KEY);

        if (! is_string($cookies)) {
            return;
        }

        try {
            $this->client->useCookies(new CookieJar(false, Crypt::decrypt($cookies)));
        } catch (DecryptException) {
            Cache::forget(self::COOKIE_CACHE_KEY);
        }
    }

    private function signIn(): void
    {
        $username = config('services.ukrainian_data.toloka.username');
        $password = config('services.ukrainian_data.toloka.password');

        if (! $username || ! $password) {
            throw new SourceBlockedException('Set TOLOKA_USERNAME and TOLOKA_PASSWORD in .env to read Hurtom');
        }

        $this->client->post($this->source(), self::BASE_URL . '/login.php', [
            'username' => $username,
            'password' => $password,
            'autologin' => 'on',
            'ssl' => 'on',
            'redirect' => 'index.php',
            'login' => 'Вхід',
        ]);
    }

    /**
     * @return iterable<PageRef>
     */
    private function topicReference(Element $link, ?string $section): iterable
    {
        if (preg_match('/^\/?t(\d+)$/', (string) $link->getAttribute('href'), $match)) {
            yield new PageRef("toloka-{$match[1]}", $this->source(), self::BASE_URL . "/t{$match[1]}", $section, HtmlText::text($link));
        }
    }

    /**
     * Read the "Аудіо" and "Субтитри" blocks: a heading followed by "ключ: значення" lines.
     *
     * @param list<string> $lines
     *
     * @return array{list<AudioTrack>, list<SubtitleTrack>, list<string>}
     */
    private function tracks(array $lines): array
    {
        $blocks = [];
        $values = [];
        $block = null;
        $translators = [];
        $members = [];

        foreach ($lines as $line) {
            if (preg_match('/^(аудіо|звукова доріжка|субтитри|написи)\b([^:]*):?\s*(.*)$/iu', $line, $match) && preg_match('/:|^\p{L}+(?:\s*[#№-]?\s*\d+)?$/u', $line)) {
                $isAudio = in_array(mb_strtolower($match[1]), ['аудіо', 'звукова доріжка'], true);
                $block = count($blocks);
                $blocks[] = ['audio' => $isAudio, 'heading' => $match[1] . $match[2], 'value' => $match[3]];
            } elseif ($block !== null && preg_match(self::BLOCK_KEYS, $line, $match) && ! $this->isTranslatorCredit($match[1], $match[2])) {
                $values[$block][mb_strtolower($match[1])] ??= $match[2];
            } elseif (preg_match('/^переклад(?:ач\p{L}*| субтитрів| виконано)?\s*:\s*(.+)$/iu', $line, $match)) {
                $translators = [...$translators, ...NameList::parse($match[1])];
                $block = null;
            } elseif (preg_match('/^(?:озвучення|озвучування|озвучили|ролі (?:озвучили|дублювали)|тексти? читали?)(?:\s+українською)?\s*:\s*(.+)$/iu', $line, $match)) {
                $members = NameList::parse($match[1]);
                $block = null;
            } elseif (preg_match(self::LABELS, $line)) {
                $block = null;
            }
        }

        $audio = [];
        $subtitles = [];

        foreach ($blocks as $index => ['audio' => $isAudio, 'heading' => $heading, 'value' => $value]) {
            $keys = $values[$index] ?? [];
            $language = $keys['мова'] ?? $value;

            if (preg_match('/^(?:немає|відсутні|нема|-|—)/iu', $language)) {
                continue;
            }

            $description = $keys['переклад'] ?? '';
            [$typeText, $team] = array_pad(array_map(trim(...), explode('|', $description, 2)), 2, '');
            $team = $team ?: trim(explode('|', $language, 2)[1] ?? '');

            foreach ($this->languages($language) ?: [null] as $code) {
                if ($isAudio) {
                    $audio[] = new AudioTrack($code, DubTypeEnum::fromText($typeText ?: $value), $typeText ?: null, $team ?: null);
                } else {
                    $format = preg_match('/\b(ass|ssa|srt|sub|sup|pgs|vtt)\b/i', $keys['формат'] ?? '', $match) ? strtolower($match[1]) : null;
                    $kind = SubtitleKindEnum::fromText($language . ' ' . ($keys['тип'] ?? '')) ?? SubtitleKindEnum::fromText($heading . ' ' . $value);
                    $subtitles[] = new SubtitleTrack($code, $kind, $format, $team ?: null);
                }
            }
        }

        $dubs = array_keys(array_filter($audio, static fn (AudioTrack $track): bool => $track->isUkrainianDub()));

        if ($members !== [] && count($dubs) === 1) {
            $track = $audio[$dubs[0]];
            $audio[$dubs[0]] = new AudioTrack($track->language, $track->type, $track->typeText, $track->team, $members);
        }

        return [array_values($audio), $subtitles, array_values(array_unique($translators))];
    }
}
