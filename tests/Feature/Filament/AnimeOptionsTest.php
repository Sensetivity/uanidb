<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use App\Filament\Resources\Animes\Schemas\RelatedAnimeFields;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Characters\RelationManagers\AnimesRelationManager as CharacterAnimes;
use App\Filament\Resources\Characters\RelationManagers\VoiceActorsRelationManager;
use App\Filament\Resources\Episodes\Pages\CreateEpisode;
use App\Filament\Resources\Episodes\Pages\EditEpisode;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Genres\Pages\EditGenre;
use App\Filament\Resources\Genres\RelationManagers\AnimesRelationManager as GenreAnimes;
use App\Filament\Resources\Seasons\Pages\EditSeason;
use App\Filament\Resources\Seasons\RelationManagers\AnimesRelationManager as SeasonAnimes;
use App\Filament\Resources\Themes\Pages\EditTheme;
use App\Filament\Resources\Themes\RelationManagers\AnimesRelationManager as ThemeAnimes;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\Season;
use App\Models\Theme;
use App\Models\User;
use Closure;
use Filament\Actions\AttachAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeOptionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{class-string, class-string, class-string<Model>, array<string, mixed>, array<string, mixed>}>
     */
    public static function attachActions(): array
    {
        return [
            'genre' => [GenreAnimes::class, EditGenre::class, Genre::class, [], []],
            'theme' => [ThemeAnimes::class, EditTheme::class, Theme::class, [], []],
            'season' => [SeasonAnimes::class, EditSeason::class, Season::class, [], ['premiere' => false]],
            'character' => [
                CharacterAnimes::class, EditCharacter::class, Character::class,
                ['role' => CharacterRoleEnum::Main->value], ['role' => CharacterRoleEnum::Main->value],
            ],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function exactTitles(): array
    {
        return [
            'main title' => ["Monster's Tale"],
            'other apostrophe' => ['Monster’s Tale'],
            'quoted' => ['"Monster\'s Tale"'],
            'another title' => ['tale'],
        ];
    }

    /**
     * @return array<string, array{Closure(): Select}>
     */
    public static function pickers(): array
    {
        return [
            'genre' => [static fn (): Select => self::attachField(GenreAnimes::class, EditGenre::class, Genre::class)],
            'theme' => [static fn (): Select => self::attachField(ThemeAnimes::class, EditTheme::class, Theme::class)],
            'season' => [static fn (): Select => self::attachField(SeasonAnimes::class, EditSeason::class, Season::class)],
            'character' => [static fn (): Select => self::attachField(CharacterAnimes::class, EditCharacter::class, Character::class)],
            'voice actor' => [static fn (): Select => self::attachField(VoiceActorsRelationManager::class, EditCharacter::class, Character::class, 'anime_id')],
            'episode form' => [static fn (): Select => self::field(Livewire::test(CreateEpisode::class)->instance()->getSchema('form'), 'anime_id')],
            'episode filter' => [static fn (): Select => self::filterField(ListEpisodes::class, 'anime_id')],
            'character filter' => [static fn (): Select => self::filterField(ListCharacters::class, 'animes')],
            'related anime' => [static fn (): Select => RelatedAnimeFields::make()[0]],
        ];
    }

    /**
     * @param  class-string  $manager
     * @param  class-string  $page
     * @param  class-string<Model>  $owner
     * @param  array<string, mixed>  $pivot
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('attachActions')]
    public function test_attached_anime_is_neither_offered_nor_accepted(string $manager, string $page, string $owner, array $pivot, array $data): void
    {
        $record = $owner::factory()->create();
        [$attached, $free] = Anime::factory()->count(2)->sequence(['title' => 'Naruto'], ['title' => 'Naruto Shippuuden'])->create();
        $record->animes()->attach($attached, $pivot);
        $table = Livewire::test($manager, ['ownerRecord' => $record, 'pageClass' => $page])
            ->mountAction(TestAction::make(AttachAction::class)->table());

        $this->assertSame([$free->id], array_keys(self::mountedField($table, 'recordId')->getSearchResults('Naruto')));

        $table->fillForm(['recordId' => $attached->id] + $data)
            ->callMountedAction()
            ->assertHasFormErrors(['recordId'])
            ->fillForm(['recordId' => $free->id] + $data)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing([$attached->id, $free->id], $record->animes()->pluck('animes.id')->all());
    }

    public function test_episode_and_character_filters_keep_only_the_chosen_anime(): void
    {
        $anime = $this->translated();
        $episode = Episode::factory()->for($anime)->create();
        $otherEpisode = Episode::factory()->create();
        [$character, $otherCharacter] = Character::factory()->count(2)->create();
        $character->animes()->attach($anime, ['role' => CharacterRoleEnum::Main->value]);

        Livewire::test(ListEpisodes::class)->filterTable('anime_id', $anime->id)
            ->assertCanSeeTableRecords([$episode])->assertCanNotSeeTableRecords([$otherEpisode])
            ->assertSee('Аніме: Сім’я шпигуна');
        Livewire::test(ListCharacters::class)->filterTable('animes', $anime->id)
            ->assertCanSeeTableRecords([$character])->assertCanNotSeeTableRecords([$otherCharacter])
            ->assertSee('Аніме: Сім’я шпигуна');
    }

    public function test_episode_filter_offers_only_anime_with_added_episodes(): void
    {
        $withEpisode = Anime::factory()->create(['title' => 'Naruto']);
        $withDeletedEpisode = Anime::factory()->create(['title' => 'Naruto']);
        Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::TV]);
        Episode::factory()->for($withEpisode)->create();
        Episode::factory()->for($withDeletedEpisode)->create()->delete();

        $results = self::filterField(ListEpisodes::class, 'anime_id')->getSearchResults('Naruto');

        $this->assertSame([$withEpisode->id, $withDeletedEpisode->id], array_keys($results));
    }

    public function test_episode_form_does_not_offer_or_accept_movies_of_one_part(): void
    {
        $series = Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::TV]);
        $movieInParts = Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::MOVIE, 'episode_count' => 3]);
        $movieWithEpisode = Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::MOVIE, 'episode_count' => 1]);
        $movie = Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::MOVIE, 'episode_count' => 1]);
        Anime::factory()->create(['title' => 'Naruto', 'type' => AnimeTypeEnum::MOVIE, 'episode_count' => null]);
        $episode = Episode::factory()->for($movieWithEpisode)->create();

        $form = Livewire::test(CreateEpisode::class);
        $results = self::field($form->instance()->getSchema('form'), 'anime_id')->getSearchResults('Naruto');
        $this->assertSame([$series->id, $movieInParts->id, $movieWithEpisode->id], array_keys($results));

        $form->fillForm(['anime_id' => $movie->id, 'number' => 1, 'type' => 1, 'title' => 'Pilot'])
            ->call('create')
            ->assertHasFormErrors(['anime_id']);
        Livewire::test(EditEpisode::class, ['record' => $episode->id])->call('save')->assertHasNoFormErrors();
    }

    public function test_episode_is_created_for_the_chosen_anime(): void
    {
        $anime = $this->translated();

        Livewire::test(CreateEpisode::class)
            ->fillForm(['anime_id' => $anime->id, 'number' => 1, 'type' => 1, 'title' => 'Pilot'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($anime->id, Episode::query()->sole()->anime_id);
    }

    public function test_exact_mal_id_comes_first(): void
    {
        $byTitle = Anime::factory()->create(['title' => '19 Days', 'mal_id' => 500]);
        $byId = Anime::factory()->create(['title' => 'Monster', 'mal_id' => 19]);
        Anime::factory()->create(['title' => 'Naruto', 'mal_id' => 190]);

        $this->assertSame([$byId->id, $byTitle->id], array_keys(AnimeOptions::search('19')));
    }

    #[DataProvider('exactTitles')]
    public function test_exact_title_comes_before_longer_ones(string $search): void
    {
        Anime::factory()->count(30)->sequence(static fn ($sequence): array => ['title' => "A Monster's Tale {$sequence->index}"])->create();
        $exact = Anime::factory()->create(['title' => "Monster's Tale"]);
        $exact->titles()->create(['title' => 'Tale', 'language' => 'en', 'source' => AnimeTitleTypeEnum::Syn]);

        $this->assertSame($exact->id, array_key_first(AnimeOptions::search($search)));
    }

    public function test_label_exists_only_for_a_real_id(): void
    {
        $anime = $this->translated();

        $this->assertStringContainsString('Spy x Family', (string) AnimeOptions::label((string) $anime->id));

        foreach ([null, '', 'abc', "0{$anime->id}", "{$anime->id}.5", 999] as $id) {
            $this->assertNull(AnimeOptions::label($id));
        }
    }

    public function test_option_shows_both_titles_and_escapes_them(): void
    {
        $anime = Anime::factory()->create(['title' => '<i>Main</i>']);
        $anime->titles()->create(['title' => '<b>Назва</b>', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);

        $option = AnimeOptions::search('Назва')[$anime->id];

        $this->assertStringContainsString('&lt;b&gt;Назва&lt;/b&gt;', $option);
        $this->assertStringContainsString('&lt;i&gt;Main&lt;/i&gt;', $option);
        $this->assertStringNotContainsString('<b>', $option);
        $this->assertStringNotContainsString('<i>', $option);
    }

    public function test_pasted_non_breaking_space_divides_words(): void
    {
        $this->translated();

        $this->assertCount(1, AnimeOptions::search("Сім’я\u{a0}шпигуна"));
    }

    /**
     * @param  Closure(): Select  $picker
     */
    #[DataProvider('pickers')]
    public function test_picker_loads_nothing_in_advance_and_finds_by_ukrainian_title(Closure $picker): void
    {
        $anime = $this->translated();
        Episode::factory()->for($anime)->create();
        Anime::factory()->create(['title' => 'Monster']);

        $field = $picker();

        $this->assertSame([], $field->getOptions());
        $this->assertFalse($field->isPreloaded());
        $this->assertTrue($field->isHtmlAllowed());
        $results = $field->getSearchResults("Сім'я шпигуна");
        $this->assertSame([$anime->id], array_keys($results));
        $this->assertStringContainsString('Сім’я шпигуна', $results[$anime->id]);
    }

    public function test_returns_at_most_25_results(): void
    {
        Anime::factory()->count(30)->create(['title' => 'Naruto']);

        $this->assertCount(25, AnimeOptions::search('Naruto'));
    }

    public function test_words_match_in_any_order_unless_quoted(): void
    {
        $this->translated();

        $this->assertCount(1, AnimeOptions::search('шпигуна Сім’я'));
        $this->assertCount(1, AnimeOptions::search('"Сім’я шпигуна"'));
        $this->assertCount(0, AnimeOptions::search('"шпигуна Сім’я"'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  class-string  $manager
     * @param  class-string  $page
     * @param  class-string<Model>  $owner
     */
    private static function attachField(string $manager, string $page, string $owner, string $name = 'recordId'): Select
    {
        return self::mountedField(
            Livewire::test($manager, ['ownerRecord' => $owner::factory()->create(), 'pageClass' => $page])
                ->mountAction(TestAction::make(AttachAction::class)->table()),
            $name,
        );
    }

    private static function field(mixed $schema, string $name): Select
    {
        return collect($schema->getFlatFields(withHidden: true))->sole(static fn ($field): bool => $field->getName() === $name);
    }

    /**
     * @param  class-string  $page
     */
    private static function filterField(string $page, string $filter): Select
    {
        return self::field(Livewire::test($page)->instance()->getTableFiltersForm()->getComponent($filter)->getChildSchema(), 'value');
    }

    private static function mountedField(Testable $table, string $name): Select
    {
        return self::field($table->instance()->getSchema('mountedActionSchema0'), $name);
    }

    private function translated(): Anime
    {
        $anime = Anime::factory()->create(['title' => 'Spy x Family', 'type' => AnimeTypeEnum::TV]);
        $anime->titles()->create(['title' => 'Сім’я шпигуна', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);

        return $anime;
    }
}
