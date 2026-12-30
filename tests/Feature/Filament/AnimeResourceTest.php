<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use App\Filament\Resources\Animes\Pages\CreateAnime;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Season;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    /**
     * @return array<string, array{bool}>
     */
    public static function deletedStates(): array
    {
        return ['existing anime' => [false], 'deleted anime' => [true]];
    }

    public function test_can_create_anime(): void
    {
        Livewire::test(CreateAnime::class)
            ->fillForm([
                'mal_id' => 12345,
                'title' => 'Test Anime',
                'type' => AnimeTypeEnum::TV->value,
                'status' => AnimeStatusEnum::AIRING->value,
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Anime::class, [
            'mal_id' => 12345,
            'title' => 'Test Anime',
            'type' => AnimeTypeEnum::TV->value,
            'status' => AnimeStatusEnum::AIRING->value,
        ]);
    }

    public function test_can_update_anime(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->fillForm([
                'title' => 'Updated Anime Title',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertDatabaseHas(Anime::class, [
            'id' => $anime->id,
            'title' => 'Updated Anime Title',
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreateAnime::class)
            ->assertOk();
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreateAnime::class)
            ->fillForm([
                'mal_id' => null,
                'title' => null,
                'type' => null,
                'status' => null,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'mal_id' => 'required',
                'title' => 'required',
                'type' => 'required',
                'status' => 'required',
            ])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->assertOk();
    }

    public function test_image_url_is_limited_by_the_column(): void
    {
        $anime = Anime::factory()->create();
        $longest = str_pad('https://example.com/', 255, 'a');
        $page = Livewire::test(EditAnime::class, ['record' => $anime->id]);

        $page->fillForm(['source_image_url' => $longest . 'a'])->call('save')
            ->assertHasFormErrors(['source_image_url' => 'max']);
        $page->fillForm(['source_image_url' => $longest])->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($longest, $anime->refresh()->source_image_url);
    }

    public function test_import_from_anidb_adds_the_ukrainian_title_and_keeps_manual_titles(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 42]);
        $manual = $anime->titles()->create([
            'title' => 'Ручна назва',
            'language' => 'uk',
            'source' => AnimeTitleTypeEnum::Manual,
        ]);
        Storage::fake('local')->put('anidb/titles.xml', <<<'XML'
            <animetitles><anime aid="42">
                <title type="official" xml:lang="uk">Українська назва</title>
                <title type="official" xml:lang="en">English title</title>
            </anime></animetitles>
            XML);

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->callAction('importFromAniDb')
            ->assertNotified();

        $this->assertModelExists($manual);
        $this->assertDatabaseHas('anime_titles', [
            'anime_id' => $anime->id,
            'title' => 'Українська назва',
            'language' => 'uk',
            'source' => AnimeTitleTypeEnum::Official->value,
        ]);
        $this->assertSame(2, $anime->titles()->count());
    }

    public function test_list_does_not_query_titles_for_every_row(): void
    {
        $this->createTranslated(2);
        $few = $this->countListQueries();

        $this->createTranslated(8);

        $this->assertSame($few, $this->countListQueries());
    }

    public function test_list_filters_by_season_and_year_of_the_same_season(): void
    {
        $winter = Season::factory()->create(['season_of_year' => SeasonOfYearEnum::Winter, 'year' => 2026]);
        $lastWinter = Season::factory()->create(['season_of_year' => SeasonOfYearEnum::Winter, 'year' => 2025]);
        $summer = Season::factory()->create(['season_of_year' => SeasonOfYearEnum::Summer, 'year' => 2026]);

        $ongoing = Anime::factory()->create(['aired_from' => '2023-04-14']);
        $ongoing->seasons()->attach($winter);
        $otherSeasons = Anime::factory()->create();
        $otherSeasons->seasons()->attach([$lastWinter->id, $summer->id]);
        $premiere = Anime::factory()->create(['aired_from' => '2026-01-10']);
        $unknown = Anime::factory()->create();

        Livewire::test(ListAnimes::class)
            ->filterTable('period', ['season_of_year' => SeasonOfYearEnum::Winter->value])
            ->assertCanSeeTableRecords([$ongoing, $otherSeasons])
            ->assertCanNotSeeTableRecords([$premiere, $unknown])
            ->filterTable('period', ['season_of_year' => SeasonOfYearEnum::Winter->value, 'year' => '2026'])
            ->assertCanSeeTableRecords([$ongoing])
            ->assertCanNotSeeTableRecords([$otherSeasons, $premiere, $unknown])
            ->removeTableFilter('period', 'season_of_year')
            ->assertCanSeeTableRecords([$ongoing, $otherSeasons, $premiere])
            ->assertCanNotSeeTableRecords([$unknown])
            ->removeTableFilters()
            ->assertCanSeeTableRecords([$ongoing, $otherSeasons, $premiere, $unknown]);
    }

    public function test_list_page_renders(): void
    {
        Anime::factory()->count(3)->create();

        Livewire::test(ListAnimes::class)
            ->assertOk();
    }

    public function test_list_shows_only_the_premiere_season(): void
    {
        $anime = Anime::factory()->create();
        $anime->seasons()->attach(Season::factory()->create(['season_of_year' => SeasonOfYearEnum::Spring, 'year' => 2005]), ['is_premiere' => true]);
        $anime->seasons()->attach(Season::factory()->create(['season_of_year' => SeasonOfYearEnum::Fall, 'year' => 2026]));

        Livewire::test(ListAnimes::class)->assertTableColumnStateSet('premiere_season', 'Весна 2005', $anime);
    }

    public function test_list_shows_stored_episode_count_when_episodes_are_not_imported(): void
    {
        $movie = Anime::factory()->create(['episode_count' => 1]);

        Livewire::test(ListAnimes::class)
            ->assertTableColumnStateSet('episode_count', 1, $movie);
    }

    public function test_list_shows_the_ukrainian_title_above_the_main_one(): void
    {
        $translated = Anime::factory()->create(['title' => 'Shingeki no Kyojin']);
        $translated->titles()->create(['title' => 'Атака Титанів', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);
        $untranslated = Anime::factory()->create(['title' => 'Monster']);

        Livewire::test(ListAnimes::class)
            ->assertTableColumnStateSet('title', 'Атака Титанів', $translated)
            ->assertTableColumnHasDescription('title', 'Shingeki no Kyojin', $translated)
            ->assertTableColumnStateSet('title', 'Monster', $untranslated)
            ->assertTableColumnHasDescription('title', null, $untranslated);
    }

    #[DataProvider('deletedStates')]
    public function test_rejects_a_repeated_mal_id(bool $deleted): void
    {
        $existing = Anime::factory()->create(['mal_id' => 19]);
        if ($deleted) {
            $existing->delete();
        }

        Livewire::test(CreateAnime::class)
            ->fillForm(['mal_id' => 19, 'title' => 'Monster', 'type' => AnimeTypeEnum::TV->value, 'status' => AnimeStatusEnum::AIRING->value])
            ->call('create')
            ->assertHasFormErrors(['mal_id' => 'Аніме з таким MAL ID вже є. Якщо його немає у списку, перевірте видалені.']);

        $this->assertSame(1, Anime::withTrashed()->count());
    }

    public function test_relation_tabs_show_counts_on_view_and_edit_pages(): void
    {
        $anime = Anime::factory()->create();
        $anime->characters()->attach(Character::factory()->count(2)->create(), ['role' => CharacterRoleEnum::Main->value]);

        foreach ([ViewAnime::class, EditAnime::class] as $page) {
            Livewire::test($page, ['record' => $anime->id])
                ->assertSee('Студії (0)')
                ->assertSee('Продюсери (0)')
                ->assertSee('Жанри (0)')
                ->assertSee('Теми (0)')
                ->assertSee('Епізоди (0)')
                ->assertSee('Персонажі (2)');
        }
    }

    public function test_view_page_renders(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertOk();
    }

    public function test_view_page_shows_links_to_other_sites_with_the_most_useful_first(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => 4563]);
        $anime->externalLinks()->createMany([
            ['name' => 'Bangumi', 'url' => 'https://bgm.tv/subject/1773'],
            ['name' => 'AniDB', 'url' => 'https://anidb.net/perl-bin/animedb.pl?show=anime&aid=4563'],
            ['name' => 'ANN', 'url' => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592'],
            ['name' => 'Wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Death_Note'],
            ['name' => 'Official Site', 'url' => 'http://www.ntv.co.jp/deathnote/'],
            ['name' => 'Broken', 'url' => 'javascript:alert(1)'],
        ]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSeeHtmlInOrder([
                'https://anidb.net/anime/4563',
                'http://www.ntv.co.jp/deathnote/', 'Офіційний сайт',
                'https://en.wikipedia.org/wiki/Death_Note', 'Вікіпедія (en)',
                'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592', 'ANN',
                'https://bgm.tv/subject/1773', 'Bangumi',
            ])
            ->assertDontSee('animedb.pl')
            ->assertDontSee('javascript:alert(1)');
    }

    public function test_view_page_shows_ukrainian_source_label(): void
    {
        $anime = Anime::factory()->create(['source_type' => SourceTypeEnum::ORIGINAL]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSee('Оригінал');
    }

    public function test_view_page_takes_the_anidb_link_from_the_import_when_the_id_is_unknown(): void
    {
        $anime = Anime::factory()->create(['anidb_id' => null]);
        $anime->externalLinks()->create(['name' => 'AniDB', 'url' => 'https://anidb.net/anime/4563']);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSeeHtml('https://anidb.net/anime/4563');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function countListQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ListAnimes::class)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function createTranslated(int $count): void
    {
        Anime::factory()->count($count)->create()->each(fn (Anime $anime) => $anime->titles()->create([
            'title' => 'Назва ' . $anime->id, 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official,
        ]));
    }
}
