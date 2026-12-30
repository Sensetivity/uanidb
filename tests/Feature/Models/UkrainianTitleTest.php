<?php

namespace Tests\Feature\Models;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\AnimeTitleDto;
use App\Domain\AnimeImport\Dto\AnimeTitleImportDto;
use App\Domain\AnimeImport\Processors\TitleProcessor;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTitleLanguageEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\PrimaryTitle;
use App\Models\Anime;
use App\Models\AnimeTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UkrainianTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_title_in_another_language_cannot_be_marked(): void
    {
        $title = $this->title(Anime::factory()->create(), 'Monster', language: 'en');

        $this->expectException(InvalidArgumentException::class);

        app(PrimaryTitle::class)->mark($title);
    }

    public function test_changing_the_language_removes_the_mark(): void
    {
        $title = $this->title(Anime::factory()->create(), 'Монстр');
        app(PrimaryTitle::class)->mark($title);

        $title->refresh()->update(['language' => 'en']);

        $this->assertFalse($title->refresh()->is_primary);
    }

    public function test_clearing_the_mark_returns_to_the_automatic_choice(): void
    {
        $anime = Anime::factory()->create();
        $this->title($anime, 'Офіційна', AnimeTitleTypeEnum::Official);
        $synonym = $this->title($anime, 'Обрана');
        app(PrimaryTitle::class)->mark($synonym);

        app(PrimaryTitle::class)->clear($synonym);

        $this->assertSame('Офіційна', $anime->refresh()->ukrainianTitle());
    }

    public function test_deleting_the_marked_title_returns_to_the_automatic_choice(): void
    {
        $anime = Anime::factory()->create();
        $this->title($anime, 'Офіційна', AnimeTitleTypeEnum::Official);
        $synonym = $this->title($anime, 'Обрана');
        app(PrimaryTitle::class)->mark($synonym);

        $synonym->delete();

        $this->assertSame('Офіційна', $anime->refresh()->ukrainianTitle());
    }

    public function test_display_titles_omit_a_missing_or_equal_ukrainian_title(): void
    {
        $translated = Anime::factory()->create(['title' => 'Shingeki no Kyojin']);
        $this->title($translated, 'Атака Титанів');
        $untranslated = Anime::factory()->create(['title' => 'Monster']);
        $this->title($untranslated, 'モンスター', language: 'ja');
        $equal = Anime::factory()->create(['title' => 'Kingdom']);
        $this->title($equal, 'Kingdom');

        $this->assertSame(['Атака Титанів', 'Shingeki no Kyojin'], $translated->displayTitles());
        $this->assertSame(['Monster', null], $untranslated->displayTitles());
        $this->assertSame(['Kingdom', null], $equal->displayTitles());
    }

    public function test_mark_survives_imports(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '5')->create();
        $this->title($anime, 'Офіційна', AnimeTitleTypeEnum::Official);
        $synonym = $this->title($anime, 'Обрана');
        app(PrimaryTitle::class)->mark($synonym);
        $provider = Mockery::mock(TitleImportProvider::class);
        $provider->shouldReceive('getAnimeUkTitles')->once()->andReturn([
            new AnimeTitleImportDto('Обрана', AnimeTitleTypeEnum::Official),
            new AnimeTitleImportDto('Нова', AnimeTitleTypeEnum::Official),
        ]);

        (new ImportAnimeTitlesAction($provider))->handle($anime, force: true);
        $this->importFromMal($anime);

        $this->assertSame('Обрана', $anime->refresh()->ukrainianTitle());
        $this->assertSame(['Обрана'], $anime->titles()->where('is_primary', true)->pluck('title')->all());
    }

    public function test_marked_mal_title_stops_belonging_to_the_import(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Монстр', AnimeTitleTypeEnum::Jikan);

        app(PrimaryTitle::class)->mark($title);
        $this->importFromMal($anime);

        $this->assertSame(AnimeTitleTypeEnum::Syn, $title->refresh()->source);
        $this->assertTrue($title->is_primary);
    }

    public function test_marked_title_wins_over_any_type(): void
    {
        $anime = Anime::factory()->create();
        $this->title($anime, 'Ручна', AnimeTitleTypeEnum::Manual);
        $synonym = $this->title($anime, 'Обрана');

        app(PrimaryTitle::class)->mark($synonym);

        $this->assertSame('Обрана', $anime->ukrainianTitle());
    }

    public function test_only_one_title_stays_marked(): void
    {
        [$anime, $other] = Anime::factory()->count(2)->create();
        $first = $this->title($anime, 'Перша');
        $second = $this->title($anime, 'Друга');
        $foreign = $this->title($other, 'Чужа');
        app(PrimaryTitle::class)->mark($foreign);

        app(PrimaryTitle::class)->mark($first);
        app(PrimaryTitle::class)->mark($second);

        $this->assertSame(['Друга'], $anime->titles()->where('is_primary', true)->pluck('title')->all());
        $this->assertTrue($foreign->refresh()->is_primary);
    }

    /**
     * @param  list<array{string, AnimeTitleTypeEnum}>  $titles
     */
    #[DataProvider('titlesByType')]
    public function test_picks_the_title_by_type_and_then_by_age(array $titles, string $expected): void
    {
        $anime = Anime::factory()->create();

        foreach ($titles as [$title, $type]) {
            $this->title($anime, $title, $type);
        }

        $this->assertSame($expected, $anime->ukrainianTitle());
    }

    /**
     * @return array<string, array{list<array{string, AnimeTitleTypeEnum}>, string}>
     */
    public static function titlesByType(): array
    {
        return [
            'official before synonyms and shorts' => [[
                ['Перша', AnimeTitleTypeEnum::Syn],
                ['Скор', AnimeTitleTypeEnum::Short],
                ['Офіційна', AnimeTitleTypeEnum::Official],
                ['Друга офіційна', AnimeTitleTypeEnum::Official],
            ], 'Офіційна'],
            'manual before official' => [[
                ['Офіційна', AnimeTitleTypeEnum::Official],
                ['Ручна', AnimeTitleTypeEnum::Manual],
            ], 'Ручна'],
            'main before synonyms' => [[
                ['Синонім', AnimeTitleTypeEnum::Syn],
                ['Основна', AnimeTitleTypeEnum::Main],
            ], 'Основна'],
            'older of two synonyms' => [[
                ['Старша', AnimeTitleTypeEnum::Syn],
                ['Молодша', AnimeTitleTypeEnum::Syn],
            ], 'Старша'],
            'synonym before a short title' => [[
                ['Скор', AnimeTitleTypeEnum::Short],
                ['Синонім', AnimeTitleTypeEnum::Syn],
            ], 'Синонім'],
            'short title before a MAL one' => [[
                ['З MAL', AnimeTitleTypeEnum::Jikan],
                ['Скор', AnimeTitleTypeEnum::Short],
            ], 'Скор'],
            'blank title is ignored' => [[
                [' ', AnimeTitleTypeEnum::Manual],
                ['Синонім', AnimeTitleTypeEnum::Syn],
            ], 'Синонім'],
        ];
    }

    private function importFromMal(Anime $anime): void
    {
        (new TitleProcessor())->sync($anime, new AnimeFullDto(
            new AnimeDto(
                malId: 1,
                title: 'Monster',
                type: AnimeTypeEnum::TV,
                titles: [new AnimeTitleDto(AnimeTitleLanguageEnum::English, 'Monster')],
            ),
        ));
    }

    private function title(
        Anime $anime,
        string $title,
        AnimeTitleTypeEnum $type = AnimeTitleTypeEnum::Syn,
        string $language = 'uk',
    ): AnimeTitle {
        return $anime->titles()->create(['title' => $title, 'language' => $language, 'source' => $type]);
    }
}
