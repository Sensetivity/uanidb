<?php

namespace App\Services\UkrainianData\Providers;

use App\Contracts\Services\UkrainianData\GlassMoonApi;
use App\Contracts\Services\UkrainianData\SourceProvider;
use App\Enums\AnimeTypeEnum;
use App\Enums\DataWarningLevelEnum;
use App\Enums\SubtitleKindEnum;
use App\Enums\UkDataSourceEnum;
use App\Services\UkrainianData\Dto\AudioTrack;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Dto\RawPage;
use App\Services\UkrainianData\Dto\RecordWarning;
use App\Services\UkrainianData\Dto\SourceRecord;
use App\Services\UkrainianData\Dto\SubtitleTrack;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\Support\EpisodeListParser;
use App\Services\UkrainianData\Support\HtmlText;
use App\Services\UkrainianData\Support\NameList;
use App\Services\UkrainianData\Support\TextNormalizer;
use App\Services\UkrainianData\Support\TitleParser;
use Dom\Element;
use InvalidArgumentException;

/**
 * Pages of the Glass Moon dubbing team, read through the WordPress API of their site.
 */
class GlassMoonProvider implements SourceProvider
{
    private const LABELS = '/^(?:оригінальна назва|сценарій|жанр|країна|студія|серій|кінокомпанія|режисер|автор|рік(?!\p{L})|дата(?!\p{L})|кількість|тривалість|переклад|озвуч|закадров|текст(?!\p{L})|ролі|постер|контроль|редакт|робота(?!\p{L})|оформлення|субтитри|перелік|трейлер|реліз|онлайн|дякуємо)[^\s:]*(?:\s+[^\s:]+){0,4}\s*:/iu';
    private const LANGUAGES = ['ukr' => 'uk', 'jap' => 'ja', 'jpn' => 'ja', 'eng' => 'en', 'chi' => 'zh', 'kor' => 'ko'];
    private const SPOILER_MARK = "\u{FFFC}";
    private const TEAM = 'Glass Moon';

    /** @var array<string, int>|null */
    private ?array $categories = null;

    public function __construct(
        private readonly GlassMoonApi $api,
        private readonly TitleParser $titleParser,
    ) {}

    public function download(PageRef $reference): RawPage
    {
        $reference = $reference->html === null ? $this->reference($reference->id) : $reference;

        return RawPage::fromReference($reference, (string) $reference->html);
    }

    public function pages(): iterable
    {
        yield from $this->query();
    }

    public function parse(RawPage $page): SourceRecord
    {
        $document = HtmlText::document($page->html);
        $content = $document->querySelector('div.content');
        $title = $this->titleParser->parse(HtmlText::text($document->querySelector('h1.entry-title')) ?? '');
        $heading = $this->titleParser->parse(HtmlText::text($content?->querySelector('h1')) ?? '');
        $isFilm = $page->section === GlassMoonApi::FILMS;
        $seasons = $title->seasons ?: $heading->seasons;

        $spoilers = $content ? $this->detachSpoilers($content) : [];
        $links = $content ? HtmlText::links($content) : [];
        $description = $content ? $this->description($content) : null;
        $lines = $content ? HtmlText::lines($content) : [];
        $technical = array_values(array_filter($spoilers, static fn (array $spoiler): bool => preg_match('/технічн/iu', $spoiler['heading']) === 1));
        $technicalLines = $technical === [] ? [] : HtmlText::lines($technical[0]['body']);

        $members = NameList::parse($this->label($lines, '(?:(?:закадрове\s+)?озвучування|(?:закадрове\s+)?озвучення|озвучили|текст читали|ролі озвучували|ролі озвучили|переклад та озвучення|озвучення та переклад)') ?? '');
        $translators = NameList::parse($this->label($lines, '(?:переклад|переклад та озвучення|озвучення та переклад)') ?? '');
        $audio = $this->audio($technicalLines, $members);
        $subtitles = $this->subtitles($technicalLines);
        $episodes = EpisodeListParser::parse(array_column($spoilers, 'heading'), count($seasons) === 1 ? $seasons[0] : null);
        [$available, $total] = $isFilm ? [null, null] : $this->episodeCounts($lines);
        $year = preg_match('/\b((?:19|20)\d{2})\b/', $this->label($lines, '(?:рік|дата)\s+виходу') ?? '', $match) ? (int) $match[1] : null;
        $type = $title->type ?? $heading->type;
        $original = $title->titlesOriginal ?: $heading->titlesOriginal ?: $this->originalTitle($lines);
        $warnings = [];

        if (! $isFilm && $episodes === []) {
            $warnings[] = new RecordWarning('no_episode_titles', DataWarningLevelEnum::Info, 'Немає назв серій');
        }

        if ($description === null) {
            $warnings[] = new RecordWarning('no_description', DataWarningLevelEnum::Info, 'Немає опису');
        }

        if ($original === []) {
            $warnings[] = new RecordWarning('no_original_title', DataWarningLevelEnum::Info, 'Немає оригінальної назви');
        }

        return new SourceRecord(
            id: $page->id,
            source: $page->source,
            url: $page->url,
            section: $page->section,
            fetchedAt: $page->fetchedAt,
            type: $isFilm ? AnimeTypeEnum::MOVIE : $type,
            linkedRecords: $this->linkedRecords($links),
            titlesUk: $title->titlesUk ?: $heading->titlesUk,
            titlesOriginal: $original,
            yearFrom: $title->yearFrom ?? $year,
            yearTo: $title->yearTo ?? $year,
            seasons: $seasons,
            description: $description,
            episodesAvailable: $available,
            episodesTotal: $total,
            episodes: $episodes,
            hasUkrainianDub: $audio === [] ? null : array_any($audio, static fn (AudioTrack $track): bool => $track->isUkrainianDub()),
            hasUkrainianSubtitles: $audio === [] && $subtitles === [] ? null : array_any($subtitles, static fn (SubtitleTrack $track): bool => $track->isUkrainianSubtitle()),
            audio: $audio,
            subtitles: $subtitles,
            translators: $translators,
            warnings: $warnings,
        );
    }

    public function reference(string $idOrUrl): PageRef
    {
        if (preg_match('/^(?:glassmoon-)?(\d+)$/', $idOrUrl, $match)) {
            $page = $this->api->page((int) $match[1]);
        } elseif (preg_match('#^https?://gwean-maslinka\.kiev\.ua/([\w-]+)/?$#', $idOrUrl, $match)) {
            $page = $this->api->page($match[1]);
        } else {
            throw new InvalidArgumentException("Not a Glass Moon page: {$idOrUrl}");
        }

        if ($page === null) {
            throw new SourceRequestException("Glass Moon page not found: {$idOrUrl}", 404);
        }

        return $this->pageReference($page);
    }

    public function search(string $query): iterable
    {
        yield from $this->query($query);
    }

    public function source(): UkDataSourceEnum
    {
        return UkDataSourceEnum::GlassMoon;
    }

    /**
     * @param list<string> $lines
     * @param list<string> $members
     *
     * @return list<AudioTrack>
     */
    private function audio(array $lines, array $members): array
    {
        $tracks = [];

        foreach ($lines as $line) {
            if (preg_match('/^аудіо[^:]*:\s*(.+)$/iu', $line, $match)) {
                $language = self::LANGUAGES[strtolower(substr($match[1], 0, 3))] ?? null;
                $tracks[] = $language === 'uk'
                    ? new AudioTrack('uk', team: self::TEAM, members: $members)
                    : new AudioTrack($language);
            }
        }

        return $tracks === [] && $members !== [] ? [new AudioTrack('uk', team: self::TEAM, members: $members)] : $tracks;
    }

    /**
     * @return array<string, int>
     */
    private function categories(): array
    {
        return $this->categories ??= $this->api->categories();
    }

    /**
     * The text stands between the view counter and the donation line or the first spoiler.
     */
    private function description(Element $content): ?string
    {
        $paragraphs = [];
        $beforeCounter = [];
        $isAfterCounter = false;

        foreach (HtmlText::lines($content) as $line) {
            if (preg_match('/^\d+$/', $line)) {
                $beforeCounter = $paragraphs;
                $paragraphs = [];
                $isAfterCounter = true;

                continue;
            }

            if (preg_match('/^(?:цінуєш|озвучено\s+\d|перелік фільмів|субтитри\s.*контейнер)/iu', $line)) {
                break;
            }

            if (str_contains($line, self::SPOILER_MARK)) {
                if ($paragraphs !== []) {
                    break;
                }

                continue;
            }

            if (preg_match(self::LABELS, $line)) {
                if ($isAfterCounter && $paragraphs !== []) {
                    break;
                }

                $paragraphs = [];
            } elseif (! preg_match('/^спільний про[єе]кт/iu', $line)) {
                $paragraphs[] = $line;
            }
        }

        foreach ([$paragraphs, $beforeCounter] as $candidate) {
            if (array_any($candidate, static fn (string $line): bool => mb_strlen($line) >= 50)) {
                return implode("\n", $candidate);
            }
        }

        return null;
    }

    /**
     * @return list<array{heading: string, body: Element}>
     */
    private function detachSpoilers(Element $content): array
    {
        $spoilers = [];

        while ($spoiler = $content->querySelector('div.su-spoiler')) {
            $body = $spoiler->querySelector('div.su-spoiler-content');

            if ($body) {
                $spoilers[] = ['heading' => HtmlText::text($spoiler->querySelector('div.su-spoiler-title')) ?? '', 'body' => $body];
            }

            $spoiler->replaceWith("\n" . self::SPOILER_MARK);
        }

        return $spoilers;
    }

    /**
     * @param list<string> $lines
     *
     * @return array{int|null, int|null}
     */
    private function episodeCounts(array $lines): array
    {
        $total = preg_match('/\d+/', $this->label($lines, 'кількість\s+(?:сері[йїя]|епізодів)') ?? '', $match) ? (int) $match[0] : null;

        foreach ($lines as $line) {
            if (preg_match('/^озвучено\s+(\d+)(?:\s*[-–]\s*(\d+))?\s*(?:з|із)\s*(\d+)?/iu', $line, $match)) {
                return [(int) (($match[2] ?? '') ?: $match[1]), isset($match[3]) ? (int) $match[3] : $total];
            }
        }

        // The site shows a progress bar only while a release is incomplete.
        return [$total, $total];
    }

    /**
     * Value of a "Назва: значення" line. Older pages put the value on the next line.
     *
     * @param list<string> $lines
     */
    private function label(array $lines, string $pattern): ?string
    {
        foreach ($lines as $index => $line) {
            if (preg_match("/^{$pattern}\s*:\s*(.*)$/iu", $line, $match)) {
                if ($match[1] !== '') {
                    return $match[1];
                }

                $next = $lines[$index + 1] ?? null;

                return $next === null || preg_match(self::LABELS, $next) ? null : $next;
            }
        }

        return null;
    }

    /**
     * @param list<string> $links
     *
     * @return list<string>
     */
    private function linkedRecords(array $links): array
    {
        $records = [];

        foreach ($links as $link) {
            if (preg_match('#^https?://(?:www\.)?toloka\.to/t(\d+)#', $link, $match)) {
                $records[] = "toloka-{$match[1]}";
            }
        }

        return array_values(array_unique($records));
    }

    /**
     * Original title written as a separate line above the metadata.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private function originalTitle(array $lines): array
    {
        if (($labelled = $this->label($lines, 'оригінальна назва')) !== null) {
            return $this->titleParser->parse($labelled)->titlesOriginal;
        }

        foreach ($lines as $line) {
            if (preg_match(self::LABELS, $line)) {
                break;
            }

            $titles = $this->titleParser->parse($line);

            if ($titles->titlesUk === [] && preg_match('/\p{Latin}{2}/u', $line)) {
                return $titles->titlesOriginal;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $page
     */
    private function pageReference(array $page): PageRef
    {
        $isSeries = in_array($this->categories()[GlassMoonApi::SERIES] ?? null, $page['categories'] ?? [], true);

        return new PageRef(
            "glassmoon-{$page['id']}",
            $this->source(),
            $page['link'],
            $isSeries ? GlassMoonApi::SERIES : GlassMoonApi::FILMS,
            $page['modified'],
            html: "<h1 class=\"entry-title\">{$page['title']['rendered']}</h1>\n<div class=\"content\">{$page['content']['rendered']}</div>",
        );
    }

    /**
     * @return iterable<PageRef>
     */
    private function query(?string $search = null): iterable
    {
        foreach ($this->api->pages(array_values($this->categories()), $search) as $page) {
            yield $this->pageReference($page);
        }
    }

    /**
     * @param list<string> $lines
     *
     * @return list<SubtitleTrack>
     */
    private function subtitles(array $lines): array
    {
        $tracks = [];

        foreach ($lines as $line) {
            if (! preg_match('/^субтитри[^:]*:\s*(.+)$/iu', $line, $match) || preg_match('/^(?:немає|нема|відсутні|-|–|—)/iu', $match[1])) {
                continue;
            }

            $format = preg_match('/\b(ass|ssa|srt|sup|pgs|vtt)\b/i', $match[1], $found) ? strtolower($found[1]) : null;
            $tracks[] = new SubtitleTrack('uk', SubtitleKindEnum::fromText(TextNormalizer::clean($match[1])), $format, self::TEAM);
        }

        return $tracks;
    }
}
