<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Filament\Resources\Episodes\Pages\CreateEpisode;
use App\Filament\Resources\Episodes\Pages\EditEpisode;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Episodes\Pages\ViewEpisode;
use App\Models\Anime;
use App\Models\Episode;
use App\Models\ImportLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EpisodeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_bulk_anidb_import_updates_only_selected_episodes_with_a_mapping(): void
    {
        $mapped = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        [$selected, $translated, $unselected] = Episode::factory()->count(3)->for($mapped)
            ->sequence(['number' => 1, 'title_uk' => null], ['number' => 2, 'title_uk' => 'Ручна назва'], ['number' => 3, 'title_uk' => null])
            ->create()->all();
        $unmapped = Episode::factory()->for(Anime::factory()->create())->create(['title_uk' => null]);
        $this->mock(TitleImportProvider::class)->shouldReceive('getEpisodeUkTitle')->once()
            ->andReturn(new EpisodeTitleImportDto('Перший'));

        Livewire::test(ListEpisodes::class)
            ->selectTableRecords([$selected, $translated, $unmapped])
            ->callAction(TestAction::make('importAniDbTitles')->table()->bulk())
            ->assertNotified();

        $this->assertSame('Перший', $selected->refresh()->title_uk);
        $this->assertSame('Ручна назва', $translated->refresh()->title_uk);
        $this->assertNull($unselected->refresh()->title_uk);
        $this->assertNull($unmapped->refresh()->title_uk);
        $this->assertSame($mapped->id, ImportLog::query()->sole()->anime_id);
    }

    public function test_can_create_episode(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(CreateEpisode::class)
            ->fillForm([
                'anime_id' => $anime->id,
                'number' => 1,
                'type' => EpisodeTypeEnum::Regular->value,
                'title' => 'Episode 1',
            ])
            ->call('create')
            ->assertNotified()
            ->assertRedirect();

        $this->assertDatabaseHas(Episode::class, [
            'anime_id' => $anime->id,
            'number' => 1,
            'type' => EpisodeTypeEnum::Regular->value,
            'title' => 'Episode 1',
        ]);
    }

    public function test_can_update_episode(): void
    {
        $episode = Episode::factory()->create();

        Livewire::test(EditEpisode::class, ['record' => $episode->id])
            ->fillForm([
                'title' => 'Updated Title',
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Episode::class, [
            'id' => $episode->id,
            'title' => 'Updated Title',
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreateEpisode::class)
            ->assertOk();
    }

    public function test_create_validates_required_fields(): void
    {
        Livewire::test(CreateEpisode::class)
            ->fillForm([
                'anime_id' => null,
                'number' => null,
                'type' => null,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'anime_id' => 'required',
                'number' => 'required',
                'type' => 'required',
            ])
            ->assertNotNotified();
    }

    public function test_edit_page_renders(): void
    {
        $episode = Episode::factory()->create();

        Livewire::test(EditEpisode::class, ['record' => $episode->id])
            ->assertOk();
    }

    public function test_episodes_are_ordered_by_anime_and_number(): void
    {
        [$first, $second] = Anime::factory()->count(2)->create()->all();
        $episodes = [
            Episode::factory()->for($second)->create(['number' => 1]),
            Episode::factory()->for($first)->create(['number' => 10]),
            Episode::factory()->for($first)->create(['number' => 2]),
        ];

        Livewire::test(ListEpisodes::class)
            ->assertTableColumnExists('number')
            ->assertCanSeeTableRecords([$episodes[2], $episodes[1], $episodes[0]], inOrder: true);
    }

    public function test_list_page_renders(): void
    {
        Episode::factory()->count(3)->create();

        Livewire::test(ListEpisodes::class)
            ->assertOk();
    }

    public function test_single_anidb_import_replaces_an_existing_episode_title(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        $episode = Episode::factory()->for($anime)->create(['title_uk' => 'Попередня назва']);
        $this->mock(TitleImportProvider::class)->shouldReceive('getEpisodeUkTitle')->once()
            ->andReturn(new EpisodeTitleImportDto('Нова назва'));

        Livewire::test(ListEpisodes::class)
            ->callAction(TestAction::make('import_anidb_title')->table($episode))
            ->assertNotified();

        $this->assertSame('Нова назва', $episode->refresh()->title_uk);
    }

    public function test_titles_share_one_column_that_is_sorted_by_the_shown_title(): void
    {
        $quoted = Episode::factory()->create(['title' => 'Romaji', 'title_en' => 'English', 'title_uk' => '«Балада»']);
        $plain = Episode::factory()->create(['title' => 'Aaa', 'title_en' => 'Aaa', 'title_uk' => 'Вальс']);
        $untranslated = Episode::factory()->create(['title' => 'Zzz', 'title_en' => 'Blues', 'title_uk' => null]);

        Livewire::test(ListEpisodes::class)
            ->assertTableColumnStateSet('display_title', '«Балада»', $quoted)
            ->assertTableColumnHasDescription('display_title', 'English · Romaji', $quoted)
            ->assertTableColumnStateSet('display_title', 'Blues', $untranslated)
            ->sortTable('display_title')
            ->assertCanSeeTableRecords([$untranslated, $quoted, $plain], inOrder: true)
            ->sortTable('display_title', 'desc')
            ->assertCanSeeTableRecords([$plain, $quoted, $untranslated], inOrder: true)
            ->searchTable('Romaji')
            ->assertCanSeeTableRecords([$quoted])
            ->assertCanNotSeeTableRecords([$plain, $untranslated])
            ->assertTableColumnHidden('deleted_at')
            ->filterTable('trashed', true)
            ->assertTableColumnVisible('deleted_at');
    }

    public function test_view_page_renders(): void
    {
        $episode = Episode::factory()->create();

        Livewire::test(ViewEpisode::class, ['record' => $episode->id])
            ->assertOk();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
