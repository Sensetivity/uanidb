<?php

namespace Tests\Feature\Models;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeTitleSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function apostrophes(): array
    {
        return [
            'straight' => ["'"],
            'right quote' => ['’'],
            'modifier letter' => ['ʼ'],
            'backtick' => ['`'],
            'left quote' => ['‘'],
        ];
    }

    #[DataProvider('titles')]
    public function test_finds_anime_once_by_any_title(string $search): void
    {
        $anime = $this->anime('Shingeki no Kyojin', ['Атака Титанів', 'На бій проти титанів']);
        $anime->titles()->create(['title' => 'Attack on Titan', 'language' => 'en', 'source' => AnimeTitleTypeEnum::Jikan]);
        $anime->titles()->create(['title' => '進撃の巨人', 'language' => 'ja', 'source' => AnimeTitleTypeEnum::Jikan]);
        $this->anime('Monster', ['Монстр']);

        $this->assertSame([$anime->id], Anime::query()->searchAnyTitle($search)->pluck('id')->all());
    }

    public function test_keeps_other_conditions(): void
    {
        $this->anime('Shingeki no Kyojin', ['Атака Титанів'], ['type' => AnimeTypeEnum::TV]);
        $movie = $this->anime('Shingeki no Kyojin Movie', ['Атака Титанів. Фільм'], ['type' => AnimeTypeEnum::MOVIE]);

        $found = Anime::query()->where('type', AnimeTypeEnum::MOVIE)->searchAnyTitle('Атака')->pluck('id')->all();

        $this->assertSame([$movie->id], $found);
    }

    public function test_mal_id_is_searched_only_when_asked(): void
    {
        $anime = $this->anime('Shingeki no Kyojin', [], ['mal_id' => 16498]);
        $this->anime('Monster', [], ['mal_id' => 19]);

        $this->assertSame([], Anime::query()->searchAnyTitle('16498')->pluck('id')->all());
        $this->assertSame([$anime->id], Anime::query()->searchTitleOrMalId('16498')->pluck('id')->all());
        $this->assertSame([$anime->id], Anime::query()->searchTitleOrMalId('649')->pluck('id')->all());
        $this->assertSame([$anime->id], Anime::query()->searchTitleOrMalId('Kyojin')->pluck('id')->all());
    }

    #[DataProvider('apostrophes')]
    public function test_treats_all_apostrophes_as_equal(string $apostrophe): void
    {
        $family = $this->anime('Spy x Family', ['Сім’я шпигуна']);
        $name = $this->anime('Kimi no Na wa.', ['Твоє ім`я']);
        $main = $this->anime("Howl's Moving Castle", []);

        $this->assertSame([$family->id], Anime::query()->searchAnyTitle("Сім{$apostrophe}я")->pluck('id')->all());
        $this->assertSame([$name->id], Anime::query()->searchAnyTitle("ім{$apostrophe}я")->pluck('id')->diff([$family->id])->values()->all());
        $this->assertSame([$main->id], Anime::query()->searchAnyTitle("Howl{$apostrophe}s")->pluck('id')->all());
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('wildcards')]
    public function test_wildcards_are_literal(string $search, array $expected): void
    {
        $this->anime('100% кохання', []);
        $this->anime('Berserk', ['Берсерк']);

        $this->assertSame($expected, Anime::query()->searchTitleOrMalId($search)->pluck('title')->all());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function titles(): array
    {
        return [
            'main title' => ['Shingeki no Kyojin'],
            'Ukrainian title' => ['Атака Титанів'],
            'Ukrainian synonym' => ['На бій проти титанів'],
            'English title' => ['attack on titan'],
            'Japanese title' => ['進撃の巨人'],
            'part of several titles' => ['итан'],
        ];
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function wildcards(): array
    {
        return [
            'percent' => ['%', ['100% кохання']],
            'underscore' => ['_', []],
            'backslash' => ['\\', []],
            'exclamation mark' => ['!', []],
        ];
    }

    /**
     * @param  list<string>  $ukrainianTitles
     * @param  array<string, mixed>  $attributes
     */
    private function anime(string $title, array $ukrainianTitles, array $attributes = []): Anime
    {
        $anime = Anime::factory()->create(['title' => $title] + $attributes);

        foreach ($ukrainianTitles as $ukrainianTitle) {
            $anime->titles()->create(['title' => $ukrainianTitle, 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Syn]);
        }

        return $anime;
    }
}
