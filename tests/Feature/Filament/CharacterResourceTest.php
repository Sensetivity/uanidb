<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Filament\Resources\Characters\Pages\CreateCharacter;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Characters\Pages\ViewCharacter;
use App\Filament\Resources\Characters\RelationManagers\AnimesRelationManager;
use App\Filament\Resources\Characters\RelationManagers\VoiceActorsRelationManager;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CharacterResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_animes_relation_manager_lists_related_animes(): void
    {
        $character = Character::factory()->create();
        $animes = Anime::factory()->count(3)->create();

        $character->animes()->attach($animes->pluck('id'), ['role' => CharacterRoleEnum::Main->value]);

        Livewire::test(AnimesRelationManager::class, [
            'ownerRecord' => $character,
            'pageClass' => ViewCharacter::class,
        ])
            ->assertOk()
            ->assertCanSeeTableRecords($character->animes);
    }

    public function test_can_create_character(): void
    {
        Livewire::test(CreateCharacter::class)
            ->fillForm([
                'name' => 'Spike Spiegel',
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Character::class, [
            'name' => 'Spike Spiegel',
        ]);
    }

    public function test_can_update_character(): void
    {
        $character = Character::factory()->create();

        Livewire::test(EditCharacter::class, ['record' => $character->id])
            ->fillForm([
                'about' => 'Нова біографія',
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Character::class, [
            'id' => $character->id,
            'about' => 'Нова біографія',
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreateCharacter::class)
            ->assertOk();
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreateCharacter::class)
            ->fillForm([
                'name' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required'])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $character = Character::factory()->create();

        Livewire::test(EditCharacter::class, ['record' => $character->id])
            ->assertOk();
    }

    public function test_image_url_is_limited_by_the_column(): void
    {
        $record = Character::factory()->create();

        Livewire::test(EditCharacter::class, ['record' => $record->id])
            ->fillForm(['source_image_url' => str_pad('https://example.com/', 256, 'a')])
            ->call('save')
            ->assertHasFormErrors(['source_image_url' => 'max']);
    }

    public function test_list_page_renders(): void
    {
        Character::factory()->count(3)->create();

        Livewire::test(ListCharacters::class)
            ->assertOk();
    }

    public function test_original_data_cannot_be_changed_after_creation(): void
    {
        $original = ['mal_id' => 1, 'name' => 'Original', 'japanese_name' => '原作'];
        $record = Character::factory()->create($original);

        Livewire::test(EditCharacter::class, ['record' => $record->id])
            ->fillForm(['mal_id' => 2, 'name' => 'Changed', 'japanese_name' => '変更'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Character::class, ['id' => $record->id, ...$original]);
    }

    public function test_rejects_the_mal_id_of_a_deleted_record(): void
    {
        Character::factory()->create(['mal_id' => 19])->delete();

        Livewire::test(CreateCharacter::class)
            ->fillForm(['mal_id' => 19, 'name' => 'Johan'])
            ->call('create')
            ->assertHasFormErrors(['mal_id' => 'Персонаж із таким MAL ID вже є. Якщо його немає у списку, перевірте видалених.']);

        $this->assertSame(1, Character::withTrashed()->count());
    }

    public function test_view_page_renders(): void
    {
        $character = Character::factory()->create();

        Livewire::test(ViewCharacter::class, ['record' => $character->id])
            ->assertOk();
    }

    public function test_view_page_renders_animes_relation_manager(): void
    {
        $character = Character::factory()->create();

        Livewire::test(ViewCharacter::class, ['record' => $character->id])
            ->assertSeeLivewire(AnimesRelationManager::class);
    }

    public function test_voice_actors_relation_manager_lists_related_voice_actors(): void
    {
        $character = Character::factory()->create();
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();

        $character->voiceActors()->attach($person->id, [
            'anime_id' => $anime->id,
            'language' => 'Japanese',
        ]);

        Livewire::test(VoiceActorsRelationManager::class, [
            'ownerRecord' => $character,
            'pageClass' => ViewCharacter::class,
        ])
            ->assertOk()
            ->assertCanSeeTableRecords($character->voiceActors);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
