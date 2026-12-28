<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Filament\Resources\Seasons\Pages\CreateSeason;
use App\Filament\Resources\Seasons\Pages\EditSeason;
use App\Filament\Resources\Seasons\Pages\ListSeasons;
use App\Filament\Resources\Seasons\Pages\ViewSeason;
use App\Filament\Resources\Seasons\RelationManagers\AnimesRelationManager;
use App\Models\Anime;
use App\Models\Season;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class SeasonResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_attaching_from_the_continuing_tab_keeps_the_premiere(): void
    {
        [$summer, $fall] = $this->neighbouringSeasons();
        $anime = Anime::factory()->create();
        $summer->animes()->attach($anime, ['is_premiere' => true]);

        $this->animesOf($fall)
            ->set('activeTab', 'continuing')
            ->mountAction(TestAction::make(AttachAction::class)->table())
            ->fillForm(['recordId' => $anime->id])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame([$summer->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
        $this->assertSame(2, $anime->seasons()->count());
    }

    public function test_attaching_from_the_premieres_tab_leaves_a_single_premiere(): void
    {
        [$summer, $fall] = $this->neighbouringSeasons();
        $anime = Anime::factory()->create();
        $summer->animes()->attach($anime, ['is_premiere' => true]);

        $this->animesOf($fall)
            ->mountAction(TestAction::make(AttachAction::class)->table())
            ->fillForm(['recordId' => $anime->id])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame([$fall->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
    }

    public function test_can_create_season(): void
    {
        Livewire::test(CreateSeason::class)
            ->fillForm([
                'year' => 2026,
                'season_of_year' => SeasonOfYearEnum::Winter->value,
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Season::class, [
            'year' => 2026,
            'season_of_year' => SeasonOfYearEnum::Winter->value,
        ]);
    }

    public function test_can_update_season(): void
    {
        $season = Season::factory()->create();

        Livewire::test(EditSeason::class, ['record' => $season->id])
            ->fillForm([
                'season_of_year' => SeasonOfYearEnum::Summer->value,
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Season::class, [
            'id' => $season->id,
            'season_of_year' => SeasonOfYearEnum::Summer->value,
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreateSeason::class)
            ->assertOk();
    }

    public function test_create_rejects_an_existing_season(): void
    {
        Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Fall]);

        Livewire::test(CreateSeason::class)
            ->fillForm(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Fall->value])
            ->call('create')
            ->assertHasFormErrors(['year' => 'unique']);

        $this->assertDatabaseCount('seasons', 1);
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreateSeason::class)
            ->fillForm([
                'year' => null,
                'season_of_year' => null,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'year' => 'required',
                'season_of_year' => 'required',
            ])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $season = Season::factory()->create();

        Livewire::test(EditSeason::class, ['record' => $season->id])
            ->assertOk();
    }

    public function test_list_page_renders(): void
    {
        Season::factory()->count(3)->create();

        Livewire::test(ListSeasons::class)
            ->assertOk();
    }

    public function test_list_shows_newest_seasons_first_with_premiere_and_continuing_counts(): void
    {
        $fall = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Fall, 'is_current' => true]);
        $winter = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Winter]);
        $older = Season::factory()->create(['year' => 2025, 'season_of_year' => SeasonOfYearEnum::Fall]);
        $fall->animes()->attach(Anime::factory()->count(2)->create(), ['is_premiere' => true]);
        $fall->animes()->attach(Anime::factory()->create());

        Livewire::test(ListSeasons::class)
            ->assertCanSeeTableRecords([$fall, $winter, $older], inOrder: true)
            ->assertTableColumnStateSet('premieres_count', 2, $fall)
            ->assertTableColumnStateSet('continuing_count', 1, $fall)
            ->assertSee('Поточний сезон');
    }

    public function test_make_premiere_action_is_hidden_for_a_premiere_and_on_the_view_page(): void
    {
        [$summer, $fall] = $this->neighbouringSeasons();
        $anime = Anime::factory()->create();
        $summer->animes()->attach($anime, ['is_premiere' => true]);
        $fall->animes()->attach($anime);

        $this->animesOf($summer)->assertActionHidden(TestAction::make('makePremiere')->table($anime));
        $this->animesOf($fall, ViewSeason::class)
            ->set('activeTab', 'continuing')
            ->assertActionHidden(TestAction::make('makePremiere')->table($anime));
    }

    public function test_make_premiere_action_moves_the_premiere_to_this_season(): void
    {
        [$summer, $fall] = $this->neighbouringSeasons();
        $anime = Anime::factory()->create();
        $summer->animes()->attach($anime, ['is_premiere' => true]);
        $fall->animes()->attach($anime);

        $this->animesOf($fall)
            ->set('activeTab', 'continuing')
            ->callAction(TestAction::make('makePremiere')->table($anime))
            ->assertNotified();

        $this->assertSame([$fall->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
        $this->assertSame(1, $anime->seasons()->count());
    }

    public function test_refresh_action_marks_the_current_season_and_links_airing_anime(): void
    {
        $this->travelTo('2026-12-26 12:00:00');
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::AIRING, 'aired_from' => '2026-07-05']);

        Livewire::test(ListSeasons::class)->callAction('refreshSeasons')->assertNotified();

        $current = Season::query()->where('is_current', true)->sole();
        $this->assertSame('Осінь 2026', $current->name);
        $this->assertSame([$anime->id], $current->continuing()->pluck('animes.id')->all());
    }

    public function test_season_has_computed_name(): void
    {
        $season = Season::factory()->create([
            'year' => 2026,
            'season_of_year' => SeasonOfYearEnum::Winter,
        ]);

        $this->assertSame('Зима 2026', $season->name);
    }

    public function test_season_tabs_separate_premieres_from_continuing_anime(): void
    {
        $season = Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Fall]);
        $spring = Season::factory()->create(['year' => 2005, 'season_of_year' => SeasonOfYearEnum::Spring]);
        [$premiere, $continuing] = Anime::factory()->count(2)->create();
        $season->animes()->attach($premiere, ['is_premiere' => true]);
        $season->animes()->attach($continuing);
        $spring->animes()->attach($continuing, ['is_premiere' => true]);

        $this->animesOf($season)
            ->assertCanSeeTableRecords([$premiere])
            ->assertCanNotSeeTableRecords([$continuing])
            ->set('activeTab', 'continuing')
            ->assertCanSeeTableRecords([$continuing])
            ->assertCanNotSeeTableRecords([$premiere])
            ->assertTableColumnStateSet('premiere', 'Весна 2005', $continuing)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$premiere, $continuing]);
    }

    public function test_view_page_renders(): void
    {
        $season = Season::factory()->create();

        Livewire::test(ViewSeason::class, ['record' => $season->id])
            ->assertOk();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function animesOf(Season $season, string $page = EditSeason::class): Testable
    {
        return Livewire::test(AnimesRelationManager::class, ['ownerRecord' => $season, 'pageClass' => $page]);
    }

    /** @return array{Season, Season} */
    private function neighbouringSeasons(): array
    {
        return [
            Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Summer]),
            Season::factory()->create(['year' => 2026, 'season_of_year' => SeasonOfYearEnum::Fall]),
        ];
    }
}
