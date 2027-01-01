<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Characters\Pages\ViewCharacter;
use App\Filament\Resources\Characters\RelationManagers\VoiceActorsRelationManager;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\RelationManagers\AnimesRelationManager;
use App\Filament\Resources\People\RelationManagers\VoicedCharactersRelationManager;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_biography_keeps_its_line_breaks_and_is_escaped(): void
    {
        $character = Character::factory()->create(['about' => "Height: 185 cm\nWeight: <b>70</b> kg"]);

        Livewire::test(ViewCharacter::class, ['record' => $character->id])
            ->assertSeeHtml("Height: 185 cm\nWeight: &lt;b&gt;70&lt;/b&gt; kg")
            ->assertSeeHtml('white-space: pre-line');
    }

    public function test_character_list_shows_main_anime_role_and_japanese_voice_actor(): void
    {
        $character = Character::factory()->create();
        $side = Anime::factory()->create(['title' => 'Side Story']);
        $main = Anime::factory()->create(['title' => 'Main Story']);
        $character->animes()->attach($side, ['role' => CharacterRoleEnum::Supporting->value]);
        $character->animes()->attach($main, ['role' => CharacterRoleEnum::Main->value]);
        $japanese = Person::factory()->create();
        $this->voice($character, $japanese, $main);
        $this->voice($character, $japanese, $side);
        $this->voice($character, Person::factory()->create(), $main, 'English');

        Livewire::test(ListCharacters::class)
            ->assertTableColumnStateSet('anime_title', 'Main Story', $character)
            ->assertTableColumnHasDescription('anime_title', '+1', $character)
            ->assertTableColumnStateSet('role', CharacterRoleEnum::Main, $character)
            ->assertTableColumnStateSet('seiyuu', [$japanese->name], $character);
    }

    public function test_characters_can_be_filtered_by_anime_biography_and_sync_state(): void
    {
        $anime = Anime::factory()->create();
        $complete = Character::factory()->create(['about' => 'Bio', 'details_synced_at' => now()]);
        $complete->animes()->attach($anime, ['role' => CharacterRoleEnum::Main->value]);
        $empty = Character::factory()->create(['about' => '']);

        Livewire::test(ListCharacters::class)
            ->filterTable('animes', $anime->id)
            ->assertCanSeeTableRecords([$complete])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()
            ->filterTable('about', false)
            ->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$complete])
            ->resetTableFilters()
            ->filterTable('details_synced_at', true)
            ->assertCanSeeTableRecords([$complete])->assertCanNotSeeTableRecords([$empty]);
    }

    public function test_detaching_one_staff_role_keeps_the_other(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();
        $person->animes()->attach($anime, ['role' => 'Director']);
        $person->animes()->attach($anime, ['role' => 'Script']);
        $directorRow = DB::table('anime_person')->where('role', 'Director')->value('id');

        Livewire::test(AnimesRelationManager::class, ['ownerRecord' => $person, 'pageClass' => EditPerson::class])
            ->assertSee('Режисер')->assertSee('Сценарист')
            ->callAction(TestAction::make(DetachAction::class)->table((string) $directorRow));

        $this->assertSame(['Script'], DB::table('anime_person')->pluck('role')->all());
    }

    public function test_detaching_one_voice_role_keeps_the_other_and_shows_its_anime(): void
    {
        $character = Character::factory()->create();
        $person = Person::factory()->create();
        [$first, $second] = [Anime::factory()->create(['title' => 'First Season']), Anime::factory()->create(['title' => 'Second Season'])];
        $this->voice($character, $person, $first);
        $this->voice($character, $person, $second);
        $rows = DB::table('character_voice')->orderBy('id')->pluck('id');

        Livewire::test(VoicedCharactersRelationManager::class, ['ownerRecord' => $person, 'pageClass' => EditPerson::class])
            ->assertSee('First Season')->assertSee('Second Season')
            ->callAction(TestAction::make(DetachAction::class)->table((string) $rows[0]));
        $this->assertSame([$second->id], DB::table('character_voice')->pluck('anime_id')->all());

        Livewire::test(VoiceActorsRelationManager::class, ['ownerRecord' => $character, 'pageClass' => ViewCharacter::class])
            ->assertSee('Second Season')->assertSee('Японська')->assertDontSee('First Season');
    }

    public function test_only_japanese_voice_actors_are_called_seiyuu(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        [$japanese, $english] = Person::factory()->count(2)->create()->all();
        $this->voice($character, $japanese, $anime);
        $this->voice($character, $japanese, $anime, 'English');
        $this->voice($character, $english, $anime, 'English');

        Livewire::test(ListPeople::class)
            ->assertTableColumnStateSet('roles', ['Сейю'], $japanese)
            ->assertTableColumnStateSet('roles', ['Актор озвучення'], $english);
    }

    public function test_people_can_be_filtered_by_voice_language_and_staff_role(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        [$japanese, $english, $director] = Person::factory()->count(3)->create()->all();
        $this->voice($character, $japanese, $anime);
        $this->voice($character, $english, $anime, 'English');
        $director->animes()->attach($anime, ['role' => 'Director']);

        Livewire::test(ListPeople::class)
            ->assertSee('Японська')
            ->filterTable('voice_language', 'Japanese')
            ->assertCanSeeTableRecords([$japanese])->assertCanNotSeeTableRecords([$english, $director])
            ->resetTableFilters()
            ->assertSee('Режисер')
            ->filterTable('staff_role', 'Director')
            ->assertCanSeeTableRecords([$director])->assertCanNotSeeTableRecords([$japanese, $english]);
    }

    public function test_people_list_counts_distinct_anime_and_characters(): void
    {
        $person = Person::factory()->create();
        [$first, $second] = Anime::factory()->count(2)->create()->all();
        $person->animes()->attach($first, ['role' => 'Director']);
        $person->animes()->attach($first, ['role' => 'Script']);
        $character = Character::factory()->create();
        $this->voice($character, $person, $first);
        $this->voice($character, $person, $second);

        Livewire::test(ListPeople::class)
            ->assertTableColumnStateSet('roles', ['Сейю', 'Director', 'Script'], $person)
            ->assertTableColumnExists('roles', fn (TextColumn $column): bool => $column->formatState('Script') === 'Сценарист'
                && $column->getTooltip('Script') === 'Пише сценарії епізодів.'
                && $column->getTooltip('Сейю') === 'Озвучує персонажів японською.'
                && $column->getTooltip('Script Doctor') === null, $person)
            ->assertTableColumnStateSet('anime_total', 2, $person)
            ->assertTableColumnStateSet('character_total', 1, $person);
    }

    public function test_profiles_can_be_found_by_japanese_name(): void
    {
        foreach ([[Character::class, ListCharacters::class], [Person::class, ListPeople::class]] as [$model, $page]) {
            $match = $model::factory()->create(['japanese_name' => '石塚運昇']);
            $other = $model::factory()->create();

            Livewire::test($page)->searchTable('石塚')
                ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_voice_actor_is_attached_with_a_language_chosen_from_the_list(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        $person = Person::factory()->create();

        Livewire::test(VoiceActorsRelationManager::class, ['ownerRecord' => $character, 'pageClass' => EditCharacter::class])
            ->callAction(TestAction::make(AttachAction::class)->table(), [
                'recordId' => $person->id, 'anime_id' => $anime->id, 'language' => VoiceLanguageEnum::Korean,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('character_voice', ['person_id' => $person->id, 'language' => 'Korean', 'is_manual' => true]);
    }

    public function test_voice_actors_can_be_filtered_by_language(): void
    {
        $character = Character::factory()->create();
        $anime = Anime::factory()->create();
        $this->voice($character, Person::factory()->create(['name' => 'Japanese Actor']), $anime);
        $this->voice($character, Person::factory()->create(['name' => 'English Actor']), $anime, 'English');

        Livewire::test(VoiceActorsRelationManager::class, ['ownerRecord' => $character, 'pageClass' => EditCharacter::class])
            ->filterTable('language', 'Japanese')
            ->assertSee('Japanese Actor')
            ->assertDontSee('English Actor');
    }

    public function test_voice_role_is_added_from_both_pages_but_not_twice(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        $person = Person::factory()->create();
        $role = ['anime_id' => $anime->id, 'language' => VoiceLanguageEnum::Japanese];

        Livewire::test(VoicedCharactersRelationManager::class, ['ownerRecord' => $person, 'pageClass' => EditPerson::class])
            ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $character->id, ...$role])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $character->id, ...$role])
            ->assertHasFormErrors(['language' => 'Таке озвучення вже додано.']);
        Livewire::test(VoiceActorsRelationManager::class, ['ownerRecord' => $character, 'pageClass' => EditCharacter::class])
            ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $person->id, ...$role])
            ->assertHasFormErrors(['language' => 'Таке озвучення вже додано.']);

        $voice = DB::table('character_voice')->sole();
        $this->assertSame([$character->id, $person->id, $anime->id, 'Japanese', true], [$voice->character_id, $voice->person_id, $voice->anime_id, $voice->language, (bool) $voice->is_manual]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function voice(Character $character, Person $person, Anime $anime, string $language = 'Japanese'): void
    {
        $character->voiceActors()->attach($person, ['anime_id' => $anime->id, 'language' => $language]);
    }
}
