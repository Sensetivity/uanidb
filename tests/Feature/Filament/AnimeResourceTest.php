<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Enums\SourceTypeEnum;
use App\Filament\Resources\Animes\Pages\CreateAnime;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Season;
use App\Models\Studio;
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

    public function test_can_clear_the_premiere_season(): void
    {
        $anime = Anime::factory()->create();
        $continuing = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Spring]);
        $anime->seasons()->attach(Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Winter]), ['is_premiere' => true]);
        $anime->seasons()->attach($continuing);

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->fillForm(['premiere_season' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$continuing->id], $anime->seasons()->pluck('seasons.id')->all());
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

    public function test_can_create_anime_with_a_premiere_season_and_licensors(): void
    {
        $season = Season::factory()->create();
        $licensor = Studio::factory()->create();

        Livewire::test(CreateAnime::class)
            ->fillForm([
                'mal_id' => 12345,
                'title' => 'Test Anime',
                'type' => AnimeTypeEnum::TV->value,
                'status' => AnimeStatusEnum::AIRING->value,
                'premiere_season' => $season->id,
                'licensors' => [$licensor->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $anime = Anime::query()->sole();
        $this->assertSame([$season->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
        $this->assertSame([$licensor->id], $anime->licensors()->pluck('studios.id')->all());
    }

    public function test_can_move_the_premiere_to_another_season(): void
    {
        $anime = Anime::factory()->create();
        $winter = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Winter]);
        $spring = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Spring]);
        $anime->seasons()->attach($winter, ['is_premiere' => true]);

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->assertSchemaStateSet(['premiere_season' => $winter->id])
            ->fillForm(['premiere_season' => $spring->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$spring->id], $anime->seasons()->pluck('seasons.id')->all());
        $this->assertSame([$spring->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
    }

    public function test_can_update_anime(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->fillForm([
                'synopsis_uk' => 'Новий опис',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertDatabaseHas(Anime::class, [
            'id' => $anime->id,
            'synopsis_uk' => 'Новий опис',
        ]);
    }

    public function test_can_update_broadcast_details(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->fillForm([
                'episode_count' => 24,
                'duration' => 23,
                'rating' => AnimeRatingEnum::Pg13->value,
                'source_type' => SourceTypeEnum::MANGA->value,
                'broadcast' => 'Mondays at 17:00 (JST)',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Anime::class, [
            'id' => $anime->id,
            'episode_count' => 24,
            'duration' => 23,
            'rating' => AnimeRatingEnum::Pg13->value,
            'source_type' => SourceTypeEnum::MANGA->value,
            'broadcast' => 'Mondays at 17:00 (JST)',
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
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '42')->create();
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

    public function test_original_data_cannot_be_changed_after_creation(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 1, 'title' => 'Monster']);

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->fillForm(['mal_id' => 2, 'title' => 'Changed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Anime::class, ['id' => $anime->id, 'mal_id' => 1, 'title' => 'Monster']);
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
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::Kitsu, '1376', ExternalIdSourceEnum::File)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '4563')
            ->withExternalId(AnimeExternalSiteEnum::Ann, '6592')
            ->create();
        $anime->externalLinks()->createMany([
            ['name' => 'Bangumi', 'url' => 'https://bgm.tv/subject/1773'],
            ['name' => 'Wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Death_Note'],
            ['name' => 'Official Site', 'url' => 'http://www.ntv.co.jp/deathnote/'],
            ['name' => 'Broken', 'url' => 'javascript:alert(1)'],
        ]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSeeHtmlInOrder([
                'http://www.ntv.co.jp/deathnote/', 'Офіційний сайт',
                'https://en.wikipedia.org/wiki/Death_Note', 'Вікіпедія (en)',
                'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=6592', 'ANN',
                'https://anidb.net/anime/4563', 'AniDB',
                'https://kitsu.app/anime/1376', 'Kitsu',
                'https://bgm.tv/subject/1773', 'Bangumi',
            ])
            ->assertDontSee('javascript:alert(1)');
    }

    public function test_view_page_shows_ukrainian_source_label(): void
    {
        $anime = Anime::factory()->create(['source_type' => SourceTypeEnum::ORIGINAL]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSee('Оригінал');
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
