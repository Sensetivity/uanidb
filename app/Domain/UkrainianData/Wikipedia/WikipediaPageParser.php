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
    private const string PLOT = '/^(?:(?:короткий |загальний )?(?:сюжет|опис сюжету|фабула|синопсис|завʼязка|зав\'язка)(?!\p{L})|(?:plot|premise|synopsis|story|storyline|summary)\b)/iu';

    /**
     * @return array{title: string, revision: int|null, modified_at: string|null, intro: string|null, plot_opening: string|null, plot: list<array{heading: string, text: string}>}
     */
    public function parse(string $html): array
    {
        $document = HtmlText::document($html);
        $title = HtmlText::text($document->querySelector('#firstHeading'));
        $content = $document->querySelector('#mw-content-text div.mw-parser-output');

        if ($title === null || ! $content) {
            throw new SourceRequestException('No article on the page');
        }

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
        ];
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
}
