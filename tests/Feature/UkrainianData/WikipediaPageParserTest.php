<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Wikipedia\WikipediaPageParser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WikipediaPageParserTest extends TestCase
{
    /**
     * @return array<string, array{string, list<array{heading: string, text: string}>}>
     */
    public static function sections(): array
    {
        return [
            'subsections belong to the plot' => [
                '<h2>Plot</h2><p>Opening.</p><h3>Second arc</h3><p>Later.</p><h2>Cast</h2><p>Someone.</p>',
                [['heading' => 'Plot', 'text' => 'Opening.'], ['heading' => 'Second arc', 'text' => 'Later.']],
            ],
            'plot inside another section' => [
                '<h2>Світ</h2><p>Про світ.</p><h3>Сюжет серіалу</h3><p>Завʼязка.</p><h3>Музика</h3><p>Композитор.</p>',
                [['heading' => 'Сюжет серіалу', 'text' => 'Завʼязка.']],
            ],
            'premise' => ['<h2>Premise</h2><p>Opening.</p>', [['heading' => 'Premise', 'text' => 'Opening.']]],
            'no plot' => ['<h2>Release</h2><p>In 2020.</p>', []],
        ];
    }

    public function test_a_page_without_an_article_is_an_error(): void
    {
        $this->expectException(SourceRequestException::class);

        (new WikipediaPageParser())->parse('<html><body>Checking your browser</body></html>');
    }

    public function test_an_episode_of_several_stories_keeps_its_place(): void
    {
        $article = $this->parse(
            '<p>Intro.</p><table class="wikiepisodetable"><tbody>'
            . '<tr><th rowspan="2">1</th><td class="summary">"Story A"</td></tr><tr><td class="summary">"Story B"</td></tr><tr><td>April 1</td></tr>'
            . '<tr class="expand-child"><td class="description">Start.</td></tr>'
            . '<tr><th>2</th><td>No title</td></tr><tr class="expand-child"><td class="description">Middle.</td></tr>'
            . '<tr><th>3</th><td class="summary">"Last"</td></tr><tr class="expand-child"><td class="description">The end.</td></tr>'
            . '</tbody></table>',
        );

        $this->assertSame(['Story A / Story B' => 'Start.', '#2' => 'Middle.', 'Last' => 'The end.'], array_column($article['parts'], 'text', 'title'));
    }

    public function test_the_films_of_a_table_become_parts(): void
    {
        $table = static fn (string $rows): string => "<table class=\"wikitable wikiepisodetable\"><tbody><tr><th>No.</th></tr>{$rows}</tbody></table>";
        $article = $this->parse(
            '<p>Intro.</p><h2>Plot</h2><p>Opening.</p><h2>Films</h2>'
            . $table(
                '<tr><th>1</th><td class="summary">"The First"<br/>Transliteration: "Ichi"</td></tr>'
                . '<tr class="expand-child"><td class="description"><div>One.<sup class="reference">[1]</sup> Two! Three. The end.</div></td></tr>'
                . '<tr><th>2</th><td class="summary">"The Second"</td></tr>'
                . '<tr class="expand-child"><td class="description"><div>Short.</div></td></tr>',
            )
            . $table('<tr><th>1</th><td class="summary">"Episode without a summary"</td></tr>'),
        );

        $this->assertSame([
            ['title' => 'The First', 'opening' => 'One. Two! Three.', 'text' => 'One. Two! Three. The end.'],
            ['title' => 'The Second', 'opening' => 'Short.', 'text' => 'Short.'],
        ], $article['parts']);
        $this->assertSame('Opening.', $article['plot_opening']);
    }

    public function test_the_page_becomes_an_article(): void
    {
        $article = $this->parse(
            '<div class="hatnote">For the manga, see here.</div><table class="infobox"><tr><td><p>Studio</p></td></tr></table>'
            . '<p class="mw-empty-elt"></p><p><b>Name</b> is a film.<sup class="reference">[1]</sup></p><p>It follows a hero.</p>'
            . '<div class="mw-heading"><h2>Plot</h2><span class="mw-editsection">[edit]</span></div><p>First.<style>.a{}</style></p><p>Second.</p><ul><li>Third.</li></ul>'
            . '<div class="navbox"><p>Links</p></div>',
        );

        $this->assertSame('Name: Title', $article['title']);
        $this->assertSame(1367914489, $article['revision']);
        $this->assertSame('2026-08-05T23:26:13Z', $article['modified_at']);
        $this->assertSame("Name is a film.\nIt follows a hero.", $article['intro']);
        $this->assertSame('First.', $article['plot_opening']);
        $this->assertSame([['heading' => 'Plot', 'text' => "First.\nSecond.\nThird."]], $article['plot']);
    }

    /**
     * @param list<array{heading: string, text: string}> $plot
     */
    #[DataProvider('sections')]
    public function test_the_plot_is_found_by_its_heading(string $html, array $plot): void
    {
        $article = $this->parse("<p>Intro.</p>{$html}");

        $this->assertSame($plot, $article['plot']);
        $this->assertSame($plot === [] ? null : explode("\n", $plot[0]['text'])[0], $article['plot_opening']);
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(string $content): array
    {
        return (new WikipediaPageParser())->parse(
            '<html><head><script>RLCONF={"wgRevisionId":1367914489};</script><script type="application/ld+json">{"dateModified":"2026-08-05T23:26:13Z"}</script></head>'
            . "<body><h1 id=\"firstHeading\"><i>Name: Title</i></h1><div class=\"mw-indicator\"><div class=\"mw-parser-output\">Good article</div></div><div id=\"mw-content-text\"><div class=\"mw-content-ltr mw-parser-output\"><section>{$content}</section></div></div></body></html>",
        );
    }
}
