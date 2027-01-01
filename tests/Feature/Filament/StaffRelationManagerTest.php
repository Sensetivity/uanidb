<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\StaffRelationManager;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\RelationManagers\AnimesRelationManager;
use App\Models\Anime;
use App\Models\Person;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class StaffRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_detaches_only_the_chosen_role_of_a_person(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();
        $anime->people()->attach($person, ['role' => 'Director']);
        $anime->people()->attach($person, ['role' => 'Storyboard']);
        $directing = DB::table('anime_person')->where('role', 'Director')->value('id');

        $this->manager($anime)
            ->callAction(TestAction::make(DetachAction::class)->table((string) $directing));

        $this->assertSame(['Storyboard'], $anime->people()->pluck('role')->all());
    }

    public function test_filters_people_by_role(): void
    {
        $anime = Anime::factory()->create();
        [$director, $animator] = Person::factory()->count(2)->sequence(['name' => 'Director Person'], ['name' => 'Animator Person'])->create();
        $anime->people()->attach($director, ['role' => 'Director']);
        $anime->people()->attach($animator, ['role' => 'Key Animation']);

        $this->manager($anime)
            ->filterTable('role', 'Director')
            ->assertSee('Director Person')
            ->assertDontSee('Animator Person');
    }

    public function test_person_gets_several_roles_but_not_the_same_one_twice(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();

        $this->attach($this->manager($anime), ['recordId' => $person->id, 'role' => 'Director'])->assertHasNoFormErrors();
        $this->attach($this->manager($anime), ['recordId' => $person->id, 'role' => 'In-Between Animation'])->assertHasNoFormErrors();
        $this->attach($this->manager($anime), ['recordId' => $person->id, 'role' => 'Director'])
            ->assertHasFormErrors(['role' => 'Таку роль уже додано.']);

        $this->assertEquals(['Director' => 1, 'In-Between Animation' => 1], DB::table('anime_person')->pluck('is_manual', 'role')->all());
    }

    public function test_role_is_added_from_the_page_of_a_person_but_not_twice(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();
        $manager = fn (): Testable => Livewire::test(AnimesRelationManager::class, ['ownerRecord' => $person, 'pageClass' => EditPerson::class]);

        $this->attach($manager(), ['recordId' => $anime->id, 'role' => 'Director'])->assertHasNoFormErrors();
        $this->attach($manager(), ['recordId' => $anime->id, 'role' => 'Director'])
            ->assertHasFormErrors(['role' => 'Таку роль уже додано.']);

        $this->assertEquals(['Director' => 1], DB::table('anime_person')->pluck('is_manual', 'role')->all());
    }

    public function test_shows_where_each_role_came_from(): void
    {
        $anime = Anime::factory()->create();
        $anime->people()->attach(Person::factory()->create(), ['role' => 'Director', 'is_manual' => true]);
        $anime->people()->attach(Person::factory()->create(), ['role' => 'Music']);
        [$manual, $imported] = DB::table('anime_person')->orderByDesc('is_manual')->pluck('id')->map(strval(...))->all();

        $this->manager($anime)
            ->assertTableColumnStateSet('origin', ExternalIdSourceEnum::Manual, $manual)
            ->assertTableColumnStateSet('origin', ExternalIdSourceEnum::Mal, $imported);
    }

    public function test_staff_cannot_be_changed_on_the_view_page_or_for_a_deleted_anime(): void
    {
        $anime = Anime::factory()->create();
        $deleted = Anime::factory()->create();
        $deleted->delete();

        foreach ([[$anime, ViewAnime::class], [$deleted, EditAnime::class]] as [$owner, $page]) {
            $owner->people()->attach(Person::factory()->create(), ['role' => 'Director']);
            $row = (string) DB::table('anime_person')->where('anime_id', $owner->id)->value('id');

            $this->manager($owner, $page)
                ->assertActionHidden(TestAction::make(AttachAction::class)->table())
                ->assertActionHidden(TestAction::make(DetachAction::class)->table($row));
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function attach(Testable $manager, array $data): Testable
    {
        return $manager->callAction(TestAction::make(AttachAction::class)->table(), $data);
    }

    /**
     * @param class-string $page
     */
    private function manager(Anime $anime, string $page = EditAnime::class): Testable
    {
        return Livewire::test(StaffRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => $page]);
    }
}
