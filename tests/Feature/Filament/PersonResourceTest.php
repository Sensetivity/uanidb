<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PersonResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_can_create_person(): void
    {
        Livewire::test(CreatePerson::class)
            ->fillForm([
                'name' => 'Hayao Miyazaki',
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Person::class, [
            'name' => 'Hayao Miyazaki',
        ]);
    }

    public function test_can_update_person(): void
    {
        $person = Person::factory()->create();

        Livewire::test(EditPerson::class, ['record' => $person->id])
            ->fillForm([
                'about' => 'Нова біографія',
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Person::class, [
            'id' => $person->id,
            'about' => 'Нова біографія',
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreatePerson::class)
            ->assertOk();
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreatePerson::class)
            ->fillForm([
                'name' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required'])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $person = Person::factory()->create();

        Livewire::test(EditPerson::class, ['record' => $person->id])
            ->assertOk();
    }

    public function test_image_url_is_limited_by_the_column(): void
    {
        $record = Person::factory()->create();

        Livewire::test(EditPerson::class, ['record' => $record->id])
            ->fillForm(['source_image_url' => str_pad('https://example.com/', 256, 'a')])
            ->call('save')
            ->assertHasFormErrors(['source_image_url' => 'max']);
    }

    public function test_list_page_renders(): void
    {
        Person::factory()->count(3)->create();

        Livewire::test(ListPeople::class)
            ->assertOk();
    }

    public function test_original_data_cannot_be_changed_after_creation(): void
    {
        $original = ['mal_id' => 1, 'name' => 'Original', 'japanese_name' => '原作'];
        $record = Person::factory()->create($original);

        Livewire::test(EditPerson::class, ['record' => $record->id])
            ->fillForm(['mal_id' => 2, 'name' => 'Changed', 'japanese_name' => '変更'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Person::class, ['id' => $record->id, ...$original]);
    }

    public function test_rejects_the_mal_id_of_a_deleted_record(): void
    {
        Person::factory()->create(['mal_id' => 19])->delete();

        Livewire::test(CreatePerson::class)
            ->fillForm(['mal_id' => 19, 'name' => 'Johan'])
            ->call('create')
            ->assertHasFormErrors(['mal_id' => 'Людина з таким MAL ID вже є. Якщо її немає у списку, перевірте видалених.']);

        $this->assertSame(1, Person::withTrashed()->count());
    }

    public function test_view_page_renders(): void
    {
        $person = Person::factory()->create();

        Livewire::test(ViewPerson::class, ['record' => $person->id])
            ->assertOk();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
