<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\DatePrecisionEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Studios\Pages\CreateStudio;
use App\Filament\Resources\Studios\Pages\EditStudio;
use App\Filament\Resources\Studios\Pages\ListStudios;
use App\Filament\Resources\Studios\Pages\ViewStudio;
use App\Filament\Resources\Studios\RelationManagers\AnimesRelationManager;
use App\Models\Anime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudioResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_can_create_studio(): void
    {
        Livewire::test(CreateStudio::class)
            ->fillForm([
                'name' => 'Studio Ghibli',
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Studio::class, [
            'name' => 'Studio Ghibli',
        ]);
    }

    public function test_can_update_studio(): void
    {
        $studio = Studio::factory()->create();

        Livewire::test(EditStudio::class, ['record' => $studio->id])
            ->fillForm([
                'name' => 'Updated Studio',
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Studio::class, [
            'id' => $studio->id,
            'name' => 'Updated Studio',
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreateStudio::class)
            ->assertOk();
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreateStudio::class)
            ->fillForm([
                'name' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required'])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $studio = Studio::factory()->create();

        Livewire::test(EditStudio::class, ['record' => $studio->id])
            ->assertOk();
    }

    public function test_list_page_renders(): void
    {
        Studio::factory()->count(3)->create();

        Livewire::test(ListStudios::class)
            ->assertOk();
    }

    public function test_studio_animes_are_listed_from_the_best_score(): void
    {
        $studio = Studio::factory()->create();
        $animes = Anime::factory()->count(3)->sequence(['score' => 7.0], ['score' => 9.0], ['score' => 8.0])->create();
        $studio->animes()->attach($animes->modelKeys(), ['is_main' => true]);

        Livewire::test(AnimesRelationManager::class, ['ownerRecord' => $studio, 'pageClass' => ViewStudio::class])
            ->assertCanSeeTableRecords($animes->sortByDesc('score'), inOrder: true)
            ->assertSeeHtml(AnimeResource::getUrl('view', ['record' => $animes->first()]));
    }

    public function test_view_page_escapes_the_description(): void
    {
        $studio = Studio::factory()->create(['about' => "<script>alert(1)</script>\nДругий рядок"]);

        Livewire::test(ViewStudio::class, ['record' => $studio->id])
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('Другий рядок');
    }

    public function test_view_page_renders(): void
    {
        $studio = Studio::factory()->create();

        Livewire::test(ViewStudio::class, ['record' => $studio->id])
            ->assertOk();
    }

    public function test_view_page_shows_only_the_known_part_of_the_founding_date(): void
    {
        $studio = Studio::factory()->create(['established_at' => '2005-03-01', 'established_precision' => DatePrecisionEnum::Month]);

        Livewire::test(ViewStudio::class, ['record' => $studio->id])->assertSee('03.2005')->assertDontSee('01.03.2005');
    }

    public function test_view_page_shows_studio_details_and_statistics(): void
    {
        $studio = Studio::factory()->create([
            'name_japanese' => 'マッドハウス',
            'about' => 'Опис студії',
            'established_at' => '1972-10-17',
            'source_logo_url' => 'https://cdn.myanimelist.net/logo-madhouse',
        ]);
        foreach ([[8.0, '2004-01-05'], [9.0, '2023-09-29']] as [$score, $airedFrom]) {
            $studio->animes()->attach(
                Anime::factory()->create(['score' => $score, 'aired_from' => $airedFrom]),
                ['is_main' => true],
            );
        }

        Livewire::test(ViewStudio::class, ['record' => $studio->id])
            ->assertSee(['マッドハウス', 'Опис студії', '17.10.1972', 'logo-madhouse', '8.50', '2004 – 2023']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
