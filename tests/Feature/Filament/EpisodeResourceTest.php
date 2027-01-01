<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Contracts\TitleImportProvider;
use App\Domain\AnimeImport\Dto\EpisodeTitleImportDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\EpisodesRelationManager;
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

    public function test_anime_pages_tell_the_total_from_the_added_episodes(): void
    {
        $anime = Anime::factory()->create(['episode_count' => 24]);
        Episode::factory()->for($anime)->create();
        $unknown = Anime::factory()->create(['episode_count' => null]);

        Livewire::test(EpisodesRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class])
            ->assertSee('Додано епізодів — 1, усього в аніме — 24.');
        Livewire::test(EpisodesRelationManager::class, ['ownerRecord' => $unknown, 'pageClass' => EditAnime::class])
            ->assertSee('Додано епізодів — 0, усього в аніме — невідомо.');
        Livewire::test(EditAnime::class, ['record' => $anime->id])->assertSee('Усього епізодів');
        Livewire::test(ViewAnime::class, ['record' => $anime->id])->assertSee('Усього епізодів');
        Livewire::test(ListAnimes::class)->assertSee('Усього епізодів');
    }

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
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);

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

    public function test_can_create_episode_with_mal_data_and_a_title_as_long_as_the_column(): void
    {
        $data = ['mal_id' => 7, 'number' => 1, 'title' => str_repeat('a', 500), 'title_en' => 'Beginning', 'title_ja' => '始まり'];

        Livewire::test(CreateEpisode::class)
            ->fillForm(['anime_id' => Anime::factory()->create(['type' => AnimeTypeEnum::TV])->id, 'type' => EpisodeTypeEnum::Regular->value, ...$data])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Episode::class, $data);
    }

    public function test_can_update_episode(): void
    {
        $episode = Episode::factory()->create();

        Livewire::test(EditEpisode::class, ['record' => $episode->id])
            ->fillForm([
                'title_uk' => 'Нова назва',
            ])
            ->call('save')
            ->assertNotified();

        $this->assertDatabaseHas(Episode::class, [
            'id' => $episode->id,
            'title_uk' => 'Нова назва',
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
                'title' => null,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'anime_id' => 'required',
                'number' => 'required',
                'type' => 'required',
                'title' => 'required',
            ])
            ->assertNotNotified();
    }

    public function test_dates_are_shown_in_the_ukrainian_format(): void
    {
        $episode = Episode::factory()->create(['aired' => '2006-10-06']);

        Livewire::test(ListEpisodes::class)->assertTableColumnFormattedStateSet('aired', '06.10.2006', $episode);
        Livewire::test(ViewEpisode::class, ['record' => $episode->id])->assertSee('06.10.2006');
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

    public function test_mal_data_cannot_be_changed_after_creation(): void
    {
        $original = ['mal_id' => 1, 'title' => 'Hajimari', 'title_en' => 'Beginning', 'title_ja' => '始まり', 'rating' => 4.5];
        $episode = Episode::factory()->create($original);

        Livewire::test(EditEpisode::class, ['record' => $episode->id])
            ->fillForm(['mal_id' => 2, 'title' => 'Owari', 'title_en' => 'End', 'title_ja' => '終わり', 'rating' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Episode::class, ['id' => $episode->id, ...$original]);
    }

    public function test_rejects_a_repeated_number_only_within_the_same_anime(): void
    {
        $taken = Episode::factory()->create(['number' => 5]);
        $sameAnime = Episode::factory()->for($taken->anime)->create(['number' => 6]);
        $otherAnime = Episode::factory()->create(['number' => 6]);

        Livewire::test(EditEpisode::class, ['record' => $sameAnime->id])
            ->fillForm(['number' => 5])
            ->call('save')
            ->assertHasFormErrors(['number' => 'У цього аніме вже є епізод із таким номером, можливо, серед видалених.']);
        Livewire::test(EditEpisode::class, ['record' => $otherAnime->id])
            ->fillForm(['number' => 5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(6, $sameAnime->refresh()->number);
        $this->assertSame(5, $otherAnime->refresh()->number);
    }

    public function test_relation_manager_edits_episodes_and_rejects_a_repeated_number(): void
    {
        $anime = Anime::factory()->create();
        $episode = Episode::factory()->for($anime)->create(['number' => 1]);
        Episode::factory()->for($anime)->create(['number' => 2]);
        $page = Livewire::test(EpisodesRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class]);

        $page->callAction(TestAction::make('edit')->table($episode), ['title_uk' => 'Початок'])
            ->assertHasNoFormErrors();
        $page->callAction(TestAction::make('create')->table(), ['number' => 2, 'type' => EpisodeTypeEnum::Regular->value, 'title' => 'Repeated'])
            ->assertHasFormErrors(['number' => 'У цього аніме вже є епізод із таким номером, можливо, серед видалених.']);

        $this->assertSame('Початок', $episode->refresh()->title_uk);
        $this->assertSame(2, $anime->episodes()->count());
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
