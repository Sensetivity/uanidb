<?php

namespace App\Domain\UkrainianData\Wikipedia;

use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Support\HtmlText;
use Dom\Element;

/**
 * Takes the introduction and the plot out of an article page.
 */
class WikipediaPageParser
{
    private const string IGNORED = 'table, figure, style, script, sup.reference, .mw-editsection, .mw-empty-elt, .hatnote, .navbox, .noprint, .infobox, .reflist, .metadata, .thumb';
    private const int OPENING_SENTENCES = 3;
    private const string PLOT = '/^(?:(?:короткий |загальний )?(?:сюжет|опис сюжету|фабула|синопсис|завʼязка|зав\'язка)(?!\p{L})|(?:plot|premise|synopsis|story|storyline|summary)\b)/iu';

    /**
     * @return array{title: string, revision: int|null, modified_at: string|null, intro: string|null, plot_opening: string|null, plot: list<array{heading: string, text: string}>, parts: list<array{title: string, opening: string, text: string}>}
     */
    public function parse(string $html): array
    {
        $document = HtmlText::document($html);
        $title = HtmlText::text($document->querySelector('#firstHeading'));
        $content = $document->querySelector('#mw-content-text div.mw-parser-output');

        if ($title === null || ! $content) {
            throw new SourceRequestException('No article on the page');
        }

        $parts = $this->parts($content);

        foreach ([...$content->querySelectorAll(self::IGNORED)] as $element) {
            $element->remove();
        }

        [$intro, $plot] = $this->sections($content);

        return [
            'title' => $title,
            'revision' => preg_match('/"wgRevisionId":(\d+)/', $html, $match) ? (int) $match[1] : null,
            'modified_at' => preg_match('/"dateModified":"([^"]+)"/', $html, $match) ? $match[1] : null,
            'intro' => $intro === [] ? null : implode("\n", $intro),
            'plot_opening' => $plot[0]['lines'][0] ?? null,
            'plot' => array_map(static fn (array $section): array => ['heading' => $section['heading'], 'text' => implode("\n", $section['lines'])], $plot),
            'parts' => $parts,
        ];
    }

    private function opening(string $text): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $text) ?: [$text];

        return implode(' ', array_slice($sentences, 0, self::OPENING_SENTENCES));
    }

    /**
     * Films or episodes that have their own summaries in a table.
     *
     * @return list<array{title: string, opening: string, text: string}>
     */
    private function parts(Element $content): array
    {
        $parts = [];

        foreach ($content->querySelectorAll('table.wikiepisodetable tr.expand-child') as $row) {
            foreach ([...$row->querySelectorAll('sup.reference, style')] as $element) {
                $element->remove();
            }

            $text = HtmlText::text($row->querySelector('td.description'));

            if ($text !== null) {
                $parts[] = [
                    'title' => implode(' / ', $this->titles($row)) ?: '#' . (count($parts) + 1),
                    'opening' => $this->opening($text),
                    'text' => $text,
                ];
            }
        }

        return $parts;
    }

    /**
     * @return array{list<string>, list<array{heading: string, lines: list<string>}>}
     */
    private function sections(Element $content): array
    {
        $intro = [];
        $plot = [];
        $heading = null;
        $plotLevel = null;

        foreach ($content->querySelectorAll('h2, h3, h4, h5, p, li, dd') as $element) {
            if (preg_match('/^H(\d)$/', $element->tagName, $match)) {
                $heading = HtmlText::text($element) ?? '';
                $level = (int) $match[1];

                if ($plotLevel === null || $level <= $plotLevel) {
                    $plotLevel = preg_match(self::PLOT, $heading) ? $level : null;
                }

                continue;
            }

            $text = HtmlText::text($element);

            if ($text === null || $element->parentElement?->closest('p, li, dd')) {
                continue;
            }

            if ($heading === null) {
                if ($element->tagName === 'P') {
                    $intro[] = $text;
                }
            } elseif ($plotLevel !== null) {
                $last = array_key_last($plot);

                if ($last === null || $plot[$last]['heading'] !== $heading) {
                    $plot[] = ['heading' => $heading, 'lines' => []];
                    $last = array_key_last($plot);
                }

                $plot[$last]['lines'][] = $text;
            }
        }

        return [$intro, $plot];
    }

    /**
     * An episode of several stories has a row for each title before the row with the summary.
     *
     * @return list<string>
     */
    private function titles(Element $summary): array
    {
        $titles = [];

        for ($row = $summary->previousElementSibling; $row !== null && ! $row->classList->contains('expand-child'); $row = $row->previousElementSibling) {
            $title = HtmlText::text($row->querySelector('td.summary'));

            if ($title !== null) {
                array_unshift($titles, preg_match('/^"([^"]+)"/', $title, $match) ? $match[1] : $title);
            }
        }

        return $titles;
    }
}
