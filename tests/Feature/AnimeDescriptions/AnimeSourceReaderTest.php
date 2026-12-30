<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionSourceEnum;
use App\Domain\AnimeDescriptions\Sources\AnimeSourceReader;
use App\Models\Anime;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnimeSourceReaderTest extends TestCase
{
    public function test_every_ukrainian_description_is_a_separate_source(): void
    {
        $this->putSource('anime', [
            'descriptions_uk' => [
                ['text' => 'Перший опис', 'sources' => ['toloka-1', 'anitube-2']],
                ['text' => 'Другий опис', 'sources' => ['anitube-2']],
                ['text' => 'Третій опис', 'sources' => ['glassmoon-3']],
            ],
            'releases' => [
                ['record' => 'toloka-1', 'url' => 'https://toloka.to/t1'],
                ['record' => 'anitube-2', 'url' => 'https://anitube.in.ua/2.html'],
            ],
        ]);

        $sources = $this->read();

        $this->assertSame(['Перший опис', 'Другий опис', 'Третій опис'], array_column($sources, 'text'));
        $this->assertSame(['Гуртом', 'AniTube', 'Glass Moon'], array_column($sources, 'label'));
        $this->assertSame(['https://toloka.to/t1', 'https://anitube.in.ua/2.html', null], array_column($sources, 'url'));
        $this->assertSame([DescriptionSourceEnum::Ukrainian], array_values(array_unique(array_column($sources, 'kind'), SORT_REGULAR)));
        $this->assertSame(3, app(AnimeSourceReader::class)->count($this->anime()));
    }

    public function test_mal_synopsis_is_a_source_and_a_blank_one_is_not(): void
    {
        $this->assertSame(['A detective.'], array_column($this->read('A detective.'), 'text'));
        $this->assertSame([], $this->read('  '));
    }

    public function test_records_without_a_plot_are_not_sources(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article(['plot_opening' => null])]]);
        $this->putSource('ann', ['entries' => [$this->entry(['plot' => null])]]);

        $this->assertSame([], $this->read());
        $this->assertSame(0, app(AnimeSourceReader::class)->count($this->anime()));
    }

    public function test_saved_source_is_restored_without_losses(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article(['relation' => 'franchise', 'also_used_for' => [8, 9]])]]);

        $source = $this->read()[0];

        $this->assertSame('franchise', $source->relation);
        $this->assertSame([8, 9], $source->alsoUsedFor);
        $this->assertEquals($source, SourceText::fromArray($source->toArray()));
    }

    public function test_the_plot_of_one_film_from_a_shared_article_is_labelled(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article(['part' => 'The Second'])]]);

        $this->assertSame("Intro.\n\nPlot of this very anime, \"The Second\" (opening):\nOpening.", $this->read()[0]->text);
    }

    public function test_the_plot_of_the_first_episodes_is_labelled(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article(['plot_from' => 'episodes'])]]);

        $this->assertSame("Intro.\n\nFirst episodes of this very anime (openings):\nOpening.", $this->read()[0]->text);
    }

    public function test_wikipedia_and_ann_count_once(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article(['language' => 'uk']), $this->article(['language' => 'en'])]]);
        $this->putSource('ann', ['entries' => [$this->entry(), $this->entry()]]);

        $this->assertCount(4, $this->read());
        $this->assertSame(2, app(AnimeSourceReader::class)->count($this->anime()));
    }

    public function test_wikipedia_plot_never_leaves_the_reader(): void
    {
        $this->putSource('wiki', ['articles' => [$this->article([
            'intro' => 'Вступ.',
            'plot_opening' => 'Завʼязка.',
            'plot' => [['heading' => 'Сюжет', 'text' => 'Розвʼязка.']],
        ])]]);

        $this->assertSame("Вступ.\n\nЗавʼязка.", $this->read()[0]->text);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function anime(?string $synopsis = null): Anime
    {
        return Anime::factory()->make(['mal_id' => 7, 'synopsis' => $synopsis]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function article(array $data = []): array
    {
        return $data + [
            'language' => 'en',
            'relation' => 'anime',
            'url' => 'https://en.wikipedia.org/wiki/Name',
            'also_used_for' => [],
            'intro' => 'Intro.',
            'plot_opening' => 'Opening.',
            'plot' => [],
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function entry(array $data = []): array
    {
        return $data + ['url' => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=1', 'also_used_for' => [], 'plot' => 'Plot.'];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function putSource(string $directory, array $data): void
    {
        Storage::disk('local')->put("uk-data/{$directory}/mal-7.json", (string) json_encode($data));
    }

    /**
     * @return list<SourceText>
     */
    private function read(?string $synopsis = null): array
    {
        return app(AnimeSourceReader::class)->read($this->anime($synopsis));
    }
}
