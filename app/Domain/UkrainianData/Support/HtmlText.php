<?php

namespace App\Domain\UkrainianData\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Reads HTML the way a visitor sees it: as separate lines of text.
 */
class HtmlText
{
    private const array BLOCKS = ['ADDRESS', 'ARTICLE', 'BLOCKQUOTE', 'DD', 'DIV', 'DL', 'DT', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HR', 'LI', 'OL', 'P', 'PRE', 'SECTION', 'TABLE', 'TD', 'TH', 'TR', 'UL'];
    private const array IGNORED = ['NOSCRIPT', 'SCRIPT', 'STYLE'];

    public static function document(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * @return list<string>
     */
    public static function lines(Node $node): array
    {
        $lines = array_map(TextNormalizer::clean(...), explode("\n", self::collect($node)));

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /**
     * @return list<string> Addresses of all links inside the node
     */
    public static function links(Element|HTMLDocument $node): array
    {
        $links = [];

        foreach ($node->querySelectorAll('a[href]') as $link) {
            $links[] = trim((string) $link->getAttribute('href'));
        }

        return $links;
    }

    public static function text(?Node $node): ?string
    {
        $text = TextNormalizer::clean($node->textContent ?? '');

        return $text === '' ? null : $text;
    }

    private static function collect(Node $node): string
    {
        if ($node instanceof Text) {
            return (string) preg_replace('/\s+/u', ' ', $node->data);
        }

        if ($node instanceof Element) {
            if (in_array($node->tagName, self::IGNORED, true)) {
                return '';
            }

            if ($node->tagName === 'BR') {
                return "\n";
            }
        }

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= self::collect($child);
        }

        return $node instanceof Element && in_array($node->tagName, self::BLOCKS, true) ? "\n{$text}\n" : $text;
    }
}
