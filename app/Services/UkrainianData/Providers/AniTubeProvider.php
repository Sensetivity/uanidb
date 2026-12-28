<?php

namespace App\Services\UkrainianData\Providers;

use App\Contracts\Services\UkrainianData\SourceProvider;
use App\Enums\AnimeTypeEnum;
use App\Enums\DataWarningLevelEnum;
use App\Enums\UkDataSourceEnum;
use App\Services\UkrainianData\Dto\AudioTrack;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Dto\RawPage;
use App\Services\UkrainianData\Dto\RecordWarning;
use App\Services\UkrainianData\Dto\SourceRecord;
use App\Services\UkrainianData\Dto\SubtitleTrack;
use App\Services\UkrainianData\Exceptions\SourceBlockedException;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\Support\HtmlText;
use App\Services\UkrainianData\Support\SourceHttpClient;
use App\Services\UkrainianData\Support\TextNormalizer;
use App\Services\UkrainianData\Support\TitleParser;
use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;

/**
 * Anime pages of anitube.in.ua. The listing card shows releases of every team, the page itself does not.
 */
class AniTubeProvider implements SourceProvider
{
    private const BADGES = '.dubsub, .ukr, .sub';
    private const LIST_URL = 'https://anitube.in.ua/anime/';

    public function __construct(
        private readonly SourceHttpClient $client,
        private readonly TitleParser $titleParser,
    ) {}

    public function download(PageRef $reference): RawPage
    {
        try {
            $document = HtmlText::document($this->client->get($this->source(), $reference->url));
        } catch (SourceBlockedException $exception) {
            // Some pages are only for registered visitors, while the site itself does not refuse us.
            if (str_contains((string) HtmlText::text(HtmlText::document($exception->body)->body), 'Гості не мають доступу')) {
                throw new SourceRequestException("Only for registered visitors: {$reference->url}", 403, $exception);
            }

            throw $exception;
        }

        $heading = $document->querySelector('h1.ft-title');
        $details = $this->details($document);

        if (! $heading || ! $details) {
            throw new SourceRequestException("No anime on the page: {$reference->url}");
        }

        $parts = [$heading, $details, $document->querySelector('a.pinterest-link'), $document->querySelector('.afc--cur')];
        $html = implode("\n", array_map(static fn (?Element $part): string => $part->outerHTML ?? '', $parts));

        return RawPage::fromReference($reference, $html);
    }

    public function pages(): iterable
    {
        $seen = [];
        $lastPage = 1;

        for ($number = 1; $number <= $lastPage; $number++) {
            $document = HtmlText::document($this->client->get($this->source(), self::LIST_URL . ($number > 1 ? "page/{$number}/" : '')));

            foreach (HtmlText::links($document) as $link) {
                if (preg_match('#/anime/page/(\d+)/$#', $link, $match)) {
                    $lastPage = max($lastPage, (int) $match[1]);
                }
            }

            $cards = $document->querySelectorAll('article.story');

            if ($cards->length === 0) {
                throw new SourceRequestException("No anime in the listing page {$number}");
            }

            foreach ($cards as $card) {
                $reference = $this->cardReference($card);

                // New releases move cards between pages while the listing is being read.
                if ($reference && ! isset($seen[$reference->id])) {
                    $seen[$reference->id] = true;

                    yield $reference;
                }
            }
        }
    }

    public function parse(RawPage $page): SourceRecord
    {
        $document = HtmlText::document($page->html);
        $card = HtmlText::document($page->listingHtml ?? '');
        $details = $this->details($document);
        $lines = $details ? HtmlText::lines($details) : [];
        $heading = HtmlText::text($document->querySelector('h1.ft-title')) ?? '';
        $shared = (string) $document->querySelector('a.pinterest-link')?->getAttribute('href');
        $title = $this->titleParser->parse(preg_match('/[?&]description=(.+)$/su', $shared, $match) ? $match[1] : $heading);
        $year = preg_match('/^рік виходу[^:]*:\s*(\d{4})/imu', implode("\n", $lines), $match) ? (int) $match[1] : null;
        [$available, $total] = preg_match('/^серій:\s*(\d+)(?:\s*(?:з|із)\s*(\d+)?)?/imu', implode("\n", $lines), $match)
            ? [(int) $match[1], isset($match[2]) ? (int) $match[2] : null]
            : [null, null];

        $releases = $this->releases(HtmlText::text($card->querySelector('.story_link')) ?? '');
        $audio = $this->audio($details, $releases);
        $subtitles = $this->subtitles($audio, $releases);
        [$hasDub, $hasSubtitles] = $this->badge($card, $document);
        $descriptionElement = $details?->querySelector('.my-text');
        $description = $descriptionElement ? implode("\n", HtmlText::lines($descriptionElement)) : '';
        $warnings = [new RecordWarning('no_episode_titles', DataWarningLevelEnum::Info, 'Джерело не показує назв серій')];

        if ($description === '') {
            $warnings[] = new RecordWarning('no_description', DataWarningLevelEnum::Info, 'Немає опису');
        }

        if ($title->titlesOriginal === []) {
            $warnings[] = new RecordWarning('no_original_title', DataWarningLevelEnum::Info, 'Немає оригінальної назви');
        }

        return new SourceRecord(
            id: $page->id,
            source: $page->source,
            url: $page->url,
            section: $page->section,
            fetchedAt: $page->fetchedAt,
            type: $this->type($document) ?? $title->type,
            titlesUk: $title->titlesUk,
            titlesOriginal: $title->titlesOriginal,
            yearFrom: $year ?? $title->yearFrom,
            yearTo: $year ?? $title->yearTo,
            seasons: $title->seasons,
            description: $description === '' ? null : $description,
            episodesAvailable: $available,
            episodesTotal: $total,
            hasUkrainianDub: $audio !== [] ? true : $hasDub,
            hasUkrainianSubtitles: $subtitles !== [] ? true : $hasSubtitles,
            audio: $audio,
            subtitles: $subtitles,
            translators: $this->names($details, '/xfsearch/translation/'),
            warnings: $warnings,
        );
    }

    public function reference(string $idOrUrl): PageRef
    {
        if (! preg_match('#^https?://anitube\.in\.ua/(\d+)-[^/]+\.html$#', $idOrUrl, $match)) {
            throw new InvalidArgumentException("AniTube pages open only by a full address like https://anitube.in.ua/6129-name.html: {$idOrUrl}");
        }

        return new PageRef("anitube-{$match[1]}", $this->source(), $idOrUrl);
    }

    /**
     * The site search is closed in robots.txt.
     */
    public function search(string $query): null
    {
        return null;
    }

    public function source(): UkDataSourceEnum
    {
        return UkDataSourceEnum::AniTube;
    }

    /**
     * @param list<array{team: string|null, dub: bool, dub_count: int|null, subtitles: bool, subtitles_count: int|null}> $releases
     *
     * @return list<AudioTrack>
     */
    private function audio(?Element $details, array $releases): array
    {
        $tracks = [];
        $matched = [];

        foreach ($details?->querySelectorAll('.team_list') ?? [] as $list) {
            $team = trim(HtmlText::text($list->querySelector('b')) ?? '', ' :') ?: null;
            $count = null;

            foreach ($releases as $index => $release) {
                if ($team !== null && $release['dub'] && ! isset($matched[$index]) && $this->isSameTeam($team, $release['team'])) {
                    $matched[$index] = true;
                    $count = $release['dub_count'];

                    break;
                }
            }

            $tracks[] = new AudioTrack('uk', team: $team, members: $this->names($list, '/xfsearch/voiced/'), episodesCount: $count);
        }

        // Simpler pages list the voices without teams.
        if ($tracks === [] && ($members = $this->names($details, '/xfsearch/voiced/')) !== []) {
            $dubs = array_filter($releases, static fn (array $release): bool => $release['dub']);
            $only = count($dubs) === 1 ? reset($dubs) : null;
            $tracks[] = new AudioTrack('uk', team: $only['team'] ?? null, members: $members, episodesCount: $only['dub_count'] ?? null);
            $matched = $only === null ? [] : array_fill_keys(array_keys($dubs), true);
        }

        foreach ($releases as $index => $release) {
            if ($release['dub'] && ! isset($matched[$index])) {
                $tracks[] = new AudioTrack('uk', team: $release['team'], episodesCount: $release['dub_count']);
            }
        }

        return $tracks;
    }

    /**
     * @return array{bool|null, bool|null} Whether a dub and subtitles are available
     */
    private function badge(HTMLDocument $card, HTMLDocument $page): array
    {
        $badge = $card->querySelector(self::BADGES);
        $ownBadge = $page->querySelector('.afc--cur .afc-v');

        return match (true) {
            $badge?->classList->contains('dubsub'), $ownBadge?->classList->contains('ds') => [true, true],
            $badge?->classList->contains('ukr'), $ownBadge?->classList->contains('dub') => [true, false],
            $badge?->classList->contains('sub'), $ownBadge?->classList->contains('sub') => [false, true],
            default => [null, null],
        };
    }

    private function cardReference(Element $card): ?PageRef
    {
        $link = $card->querySelector('h2 a[href]');
        $url = (string) $link?->getAttribute('href');

        if (! preg_match('#^https?://anitube\.in\.ua/(\d+)-[^/]+\.html$#', $url, $match)) {
            return null;
        }

        $release = $card->querySelector('.story_link');
        $badge = $card->querySelector(self::BADGES);
        $episodes = array_filter(HtmlText::lines($card), static fn (string $line): bool => preg_match('/^серій:|\d+\s+(?:з|із)\s+\S+\s+\(\d+/iu', $line) === 1);
        $version = [HtmlText::text($link), HtmlText::text($card->querySelector('.story_date')), HtmlText::text($release), HtmlText::text($badge), ...$episodes];

        return new PageRef(
            "anitube-{$match[1]}",
            $this->source(),
            $url,
            version: hash('xxh128', implode('|', $version)),
            listingHtml: ($badge->outerHTML ?? '') . ($release->outerHTML ?? ''),
        );
    }

    /**
     * The first .story_c_r on a page may hold only a trailer.
     */
    private function details(HTMLDocument $document): ?Element
    {
        foreach ($document->querySelectorAll('.story_c_r') as $element) {
            if (str_contains((string) $element->textContent, 'Рік виходу')) {
                return $element;
            }
        }

        return null;
    }

    private function isSameTeam(?string $first, ?string $second): bool
    {
        if ($first === null || $second === null) {
            return false;
        }

        $first = TextNormalizer::titleKey($first);
        $second = TextNormalizer::titleKey($second);

        return $first === $second || (min(mb_strlen($first), mb_strlen($second)) >= 4 && (str_starts_with($first, $second) || str_starts_with($second, $first)));
    }

    /**
     * @return list<string>
     */
    private function names(?Element $element, string $path): array
    {
        $names = [];

        foreach ($element?->querySelectorAll('a[href]') ?? [] as $link) {
            if (str_contains((string) $link->getAttribute('href'), $path) && ($name = HtmlText::text($link)) !== null) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Read "Додано 12 СУБ 12 ОЗВ (Рідний Голос) / 9 СУБ (Inari)" and "Перегляд СУБ (Inari) / ОЗВ (VRdub)".
     *
     * @return list<array{team: string|null, dub: bool, dub_count: int|null, subtitles: bool, subtitles_count: int|null}>
     */
    private function releases(string $text): array
    {
        preg_match_all('/((?:\d*\s*(?<!\p{L})(?:СУБ|ОЗВ)\p{L}*\s*)+)\(([^)]+)\)/iu', $text, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [
            'team' => preg_match('/^(?:суб|озв)/iu', trim($match[2])) ? null : trim($match[2]),
            'dub' => preg_match('/ОЗВ/iu', $match[1]) === 1,
            'dub_count' => preg_match('/(\d+)\s*ОЗВ/iu', $match[1], $count) ? (int) $count[1] : null,
            'subtitles' => preg_match('/СУБ/iu', $match[1]) === 1,
            'subtitles_count' => preg_match('/(\d+)\s*СУБ/iu', $match[1], $count) ? (int) $count[1] : null,
        ], $matches);
    }

    /**
     * @param list<AudioTrack> $audio
     * @param list<array{team: string|null, dub: bool, dub_count: int|null, subtitles: bool, subtitles_count: int|null}> $releases
     *
     * @return list<SubtitleTrack>
     */
    private function subtitles(array $audio, array $releases): array
    {
        $tracks = [];

        foreach ($releases as $release) {
            if ($release['subtitles']) {
                $track = array_find($audio, fn (AudioTrack $track): bool => $track->team !== null && $this->isSameTeam($track->team, $release['team']));
                $tracks[] = new SubtitleTrack('uk', team: $track->team ?? $release['team'], episodesCount: $release['subtitles_count']);
            }
        }

        return $tracks;
    }

    private function type(HTMLDocument $page): ?AnimeTypeEnum
    {
        $meta = mb_strtolower(HtmlText::text($page->querySelector('.afc--cur .afc-meta')) ?? '');

        return match (true) {
            str_starts_with($meta, 'тб') => AnimeTypeEnum::TV,
            str_starts_with($meta, 'ona') => AnimeTypeEnum::ONA,
            str_starts_with($meta, 'ova'), str_starts_with($meta, 'oav') => AnimeTypeEnum::OVA,
            str_starts_with($meta, 'фільм'), str_starts_with($meta, 'повнометраж') => AnimeTypeEnum::MOVIE,
            str_starts_with($meta, 'спец'), str_starts_with($meta, 'спешл') => AnimeTypeEnum::SPECIAL,
            default => null,
        };
    }
}
