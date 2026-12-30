<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Filament\Pages\CatalogQuality;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\CreateDescriptionBatch;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\ListDescriptionBatches;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\RelationManagers\RelatedAnimeRelationManager;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Characters\RelationManagers\AnimesRelationManager as CharacterAnimes;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Genres\Pages\EditGenre;
use App\Filament\Resources\Genres\RelationManagers\AnimesRelationManager as GenreAnimes;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\RelationManagers\AnimesRelationManager as PersonAnimes;
use App\Filament\Resources\Seasons\Pages\EditSeason;
use App\Filament\Resources\Seasons\RelationManagers\AnimesRelationManager as SeasonAnimes;
use App\Filament\Resources\Studios\Pages\EditStudio;
use App\Filament\Resources\Studios\RelationManagers\AnimesRelationManager as StudioAnimes;
use App\Filament\Resources\Themes\Pages\EditTheme;
use App\Filament\Resources\Themes\RelationManagers\AnimesRelationManager as ThemeAnimes;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\AnimeListRelationManager;
use App\Filament\Widgets\RecentlyImportedAnime;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\ImportLog;
use App\Models\Person;
use App\Models\Season;
use App\Models\Studio;
use App\Models\Theme;
use App\Models\User;
use App\Models\UserAnimeList;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{Closure(Collection<int, Anime>): Testable}>
     */
    public static function tables(): array
    {
        return self::tablesWithMalId() + [
            'genre' => [static function (Collection $animes): Testable {
                $genre = Genre::factory()->create();
                $genre->animes()->attach($animes);

                return self::manager(GenreAnimes::class, $genre, EditGenre::class);
            }],
            'theme' => [static function (Collection $animes): Testable {
                $theme = Theme::factory()->create();
                $theme->animes()->attach($animes);

                return self::manager(ThemeAnimes::class, $theme, EditTheme::class);
            }],
            'studio' => [static function (Collection $animes): Testable {
                $studio = Studio::factory()->create();
                $studio->animes()->attach($animes, ['is_main' => true]);

                return self::manager(StudioAnimes::class, $studio, EditStudio::class);
            }],
            'season' => [static function (Collection $animes): Testable {
                $season = Season::factory()->create();
                $season->animes()->attach($animes, ['is_premiere' => true]);

                return self::manager(SeasonAnimes::class, $season, EditSeason::class);
            }],
            'character' => [static function (Collection $animes): Testable {
                $character = Character::factory()->create();
                $character->animes()->attach($animes, ['role' => CharacterRoleEnum::Main->value]);

                return self::manager(CharacterAnimes::class, $character, EditCharacter::class);
            }],
            'person' => [static function (Collection $animes): Testable {
                $person = Person::factory()->create();
                $person->animes()->attach($animes, ['role' => 'Director']);

                return self::manager(PersonAnimes::class, $person, EditPerson::class);
            }],
            'user list' => [static function (Collection $animes): Testable {
                $user = User::factory()->create();
                $animes->each(static fn (Anime $anime) => UserAnimeList::factory()->for($user)->for($anime)->create());

                return self::manager(AnimeListRelationManager::class, $user, EditUser::class);
            }],
            'episodes' => [static function (Collection $animes): Testable {
                $animes->each(static fn (Anime $anime) => Episode::factory()->for($anime)->create());

                return Livewire::test(ListEpisodes::class);
            }],
            'import logs' => [static function (Collection $animes): Testable {
                $animes->each(static fn (Anime $anime) => ImportLog::factory()->create(['anime_id' => $anime->id]));

                return Livewire::test(ListImportLogs::class);
            }],
            'recently imported' => [static fn (): Testable => Livewire::test(RecentlyImportedAnime::class)],
        ];
    }

    /**
     * @return array<string, array{Closure(Collection<int, Anime>): Testable}>
     */
    public static function tablesWithMalId(): array
    {
        return [
            'anime' => [static fn (): Testable => Livewire::test(ListAnimes::class)],
            'catalog quality' => [static fn (): Testable => Livewire::test(CatalogQuality::class)->set('issue', 'genres')],
            'new description batch' => [static fn (): Testable => Livewire::test(CreateDescriptionBatch::class)->filterTable('sources', null)],
            'related anime' => [static function (Collection $animes): Testable {
                $anime = Anime::factory()->create(['title' => 'Owner', 'mal_id' => 3]);
                $anime->relatedAnime()->attach($animes, ['relation_type' => AnimeRelationEnum::SEQUEL]);

                return self::manager(RelatedAnimeRelationManager::class, $anime, EditAnime::class);
            }],
        ];
    }

    public function test_description_batches_are_found_by_ukrainian_title(): void
    {
        [$found, $other] = $this->animes()->map(static fn (Anime $anime): AnimeDescription => AnimeDescription::factory()->for($anime)->create())->all();

        Livewire::test(ListDescriptionBatches::class)
            ->searchTable("Сім'я шпигуна")
            ->assertCanSeeTableRecords([$found->batch])
            ->assertCanNotSeeTableRecords([$other->batch]);
    }

    /**
     * @param  Closure(Collection<int, Anime>): Testable  $table
     */
    #[DataProvider('tables')]
    public function test_every_anime_table_finds_by_ukrainian_title(Closure $table): void
    {
        $table($this->animes())
            ->assertSee(['Spy x Family', 'Monster'])
            ->searchTable("Сім'я шпигуна")
            ->assertSee('Spy x Family')
            ->assertDontSee('Monster');
    }

    public function test_global_search_finds_by_any_title_and_mal_id(): void
    {
        $this->animes();

        foreach (["Сім'я шпигуна", 'Family Spy', 'шпигуна Family', '50265'] as $search) {
            $results = AnimeResource::getGlobalSearchResults($search);

            $this->assertCount(1, $results, $search);
            $this->assertSame('Сім’я шпигуна', $results->first()->title);
            $this->assertSame(['Основна назва' => 'Spy x Family'], $results->first()->details);
        }
    }

    public function test_global_search_shows_only_the_main_title_without_a_ukrainian_one(): void
    {
        $this->animes();

        $result = AnimeResource::getGlobalSearchResults('Monster')->sole();

        $this->assertSame(['Monster', []], [$result->title, $result->details]);
    }

    /**
     * @param  Closure(Collection<int, Anime>): Testable  $table
     */
    #[DataProvider('tablesWithMalId')]
    public function test_mal_id_search_still_works(Closure $table): void
    {
        $table($this->animes())
            ->searchTable('50265')
            ->assertSee('Spy x Family')
            ->assertDontSee('Monster');
    }

    public function test_words_match_in_any_order_unless_quoted(): void
    {
        [$anime] = $this->animes()->all();

        foreach (['шпигуна Сім’я' => 1, '"Сім’я шпигуна"' => 1, '"шпигуна Сім’я"' => 0] as $search => $count) {
            Livewire::test(ListAnimes::class)->searchTable($search)->assertCountTableRecords($count);
            $this->assertCount($count, AnimeResource::getGlobalSearchResults($search), $search);
        }

        Livewire::test(ListAnimes::class)->searchTable('шпигуна Сім’я')->assertCanSeeTableRecords([$anime]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @return Collection<int, Anime>
     */
    private function animes(): Collection
    {
        $animes = Anime::factory()->count(2)->state(['last_synced_at' => now()])->sequence(
            ['title' => 'Spy x Family', 'mal_id' => 50265],
            ['title' => 'Monster', 'mal_id' => 19],
        )->create();
        $animes->first()->titles()->create(['title' => 'Сім’я шпигуна', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);

        return $animes;
    }

    /**
     * @param  class-string  $manager
     * @param  class-string  $page
     */
    private static function manager(string $manager, mixed $owner, string $page): Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $owner, 'pageClass' => $page]);
    }
}
