<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Pages\CreateAnime;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\RelatedAnimeRelationManager;
use App\Filament\Resources\Animes\Schemas\RelatedAnimeFields;
use App\Models\Anime;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RelatedAnimeRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_cannot_attach_owner_duplicate_or_deleted_title(): void
    {
        [$anime, $next, $deleted] = Anime::factory()->count(3)->create();
        $anime->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $deleted->delete();

        foreach ([$anime, $next, $deleted] as $invalid) {
            Livewire::test(RelatedAnimeRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class])
                ->callAction(TestAction::make('link')->table(), [
                    'target' => $invalid->id, 'relation_type' => AnimeRelationEnum::OTHER->value,
                ])->assertHasFormErrors(['target']);
        }

        $this->assertTrue($anime->sequels()->sole()->is($next));
    }

    public function test_changing_a_type_updates_a_matching_inverse_and_marks_the_pair_as_manual(): void
    {
        [$anime, $next] = Anime::factory()->count(2)->create();
        $anime->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $next->relatedAnime()->attach($anime, ['relation_type' => AnimeRelationEnum::PREQUEL]);

        Livewire::test(RelatedAnimeRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class])
            ->assertTableColumnStateSet('source', 'MAL', $next)
            ->callAction(TestAction::make('change')->table($next), [
                'relation_type' => AnimeRelationEnum::SIDE_STORY->value, 'inverse' => true,
            ])
            ->assertHasNoFormErrors()
            ->assertTableColumnStateSet('source', 'Вручну', $next);

        $this->assertDatabaseHas('related_anime', ['anime_id' => $anime->id, 'relation_type' => AnimeRelationEnum::SIDE_STORY->value]);
        $this->assertDatabaseHas('related_anime', ['anime_id' => $next->id, 'relation_type' => AnimeRelationEnum::PARENT_STORY->value]);
    }

    public function test_conflicting_inverse_rolls_back_the_change_and_can_be_left_untouched(): void
    {
        [$anime, $next] = Anime::factory()->count(2)->create();
        $next->relatedAnime()->attach($anime, ['relation_type' => AnimeRelationEnum::ALTERNATIVE]);
        $table = Livewire::test(RelatedAnimeRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class]);
        $data = ['target' => $next->id, 'relation_type' => AnimeRelationEnum::SEQUEL->value];

        $table->callAction(TestAction::make('link')->table(), $data + ['inverse' => true])
            ->assertHasFormErrors(['inverse']);
        $this->assertDatabaseMissing('related_anime', ['anime_id' => $anime->id]);
        $this->assertDatabaseCount('related_anime_overrides', 0);

        $table->unmountAction()->callAction(TestAction::make('link')->table(), $data + ['inverse' => false])
            ->assertHasNoFormErrors();
        $this->assertTrue($anime->sequels()->sole()->is($next));
        $this->assertDatabaseHas('related_anime', ['anime_id' => $next->id, 'relation_type' => AnimeRelationEnum::ALTERNATIVE->value]);
    }

    public function test_create_rejects_duplicate_links_before_saving_the_anime(): void
    {
        $next = Anime::factory()->create(['mal_id' => 81003]);
        $link = ['target' => $next->id, 'relation_type' => AnimeRelationEnum::SEQUEL->value];

        Livewire::test(CreateAnime::class)
            ->fillForm([
                'mal_id' => 81002,
                'title' => 'Небесна пошта 2',
                'type' => AnimeTypeEnum::TV,
                'status' => AnimeStatusEnum::AIRING,
                'links' => [$link, $link],
            ])
            ->call('create')
            ->assertHasFormErrors(['links.*.target']);

        $this->assertDatabaseMissing('animes', ['mal_id' => 81002]);
        $this->assertDatabaseCount('related_anime', 0);
    }

    public function test_create_saves_a_sequel_and_its_inverse(): void
    {
        $next = Anime::factory()->create(['mal_id' => 81003]);

        Livewire::test(CreateAnime::class)
            ->fillForm([
                'mal_id' => 81002,
                'title' => 'Небесна пошта 2',
                'type' => AnimeTypeEnum::TV,
                'status' => AnimeStatusEnum::AIRING,
                'links' => [[
                    'target' => $next->id,
                    'relation_type' => AnimeRelationEnum::SEQUEL->value,
                    'inverse' => true,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $anime = Anime::query()->where('mal_id', 81002)->sole();
        $this->assertTrue($anime->sequels()->sole()->is($next));
        $this->assertTrue($next->prequels()->sole()->is($anime));
    }

    public function test_edit_can_attach_filter_replace_and_unlink_without_deleting_anime(): void
    {
        [$anime, $first, $replacement] = Anime::factory()->count(3)->create();

        $table = Livewire::test(RelatedAnimeRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class]);
        $table->callAction(TestAction::make('link')->table(), [
            'target' => $first->id, 'relation_type' => AnimeRelationEnum::SEQUEL->value, 'inverse' => true,
        ])->assertHasNoFormErrors()
            ->filterTable('relation_type', AnimeRelationEnum::SEQUEL->value)
            ->assertCanSeeTableRecords([$first])
            ->removeTableFilters();
        $this->assertTrue($first->prequels()->sole()->is($anime));

        $table->callAction(TestAction::make('change')->table($first), [
            'target' => $replacement->id, 'relation_type' => AnimeRelationEnum::SIDE_STORY->value, 'inverse' => true,
        ])->assertHasNoFormErrors();
        $this->assertTrue($anime->relatedAnime()->sole()->is($replacement));
        $this->assertDatabaseMissing('related_anime', ['anime_id' => $first->id]);
        $this->assertDatabaseHas('related_anime', ['anime_id' => $replacement->id, 'related_anime_id' => $anime->id, 'relation_type' => AnimeRelationEnum::PARENT_STORY->value]);

        $table->callAction(TestAction::make('unlink')->table($replacement), ['inverse' => true])
            ->assertHasNoFormErrors();
        $this->assertDatabaseCount('related_anime', 0);
        $this->assertModelExists($replacement);
    }

    public function test_manage_links_opens_the_related_edit_tab_without_a_duplicate_table_link(): void
    {
        $anime = Anime::factory()->create();
        $anime->relatedAnime()->attach(Anime::factory()->count(7)->create(), ['relation_type' => AnimeRelationEnum::SIDE_STORY]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSee('Побічна історія')
            ->assertDontSee('Прямі зв’язки')
            ->assertDontSeeHtml(AnimeResource::getUrl('view', ['record' => $anime, 'relation' => 'related']) . '#content.relationManagerTabs')
            ->assertSee('Керувати зв’язками')
            ->assertSeeHtml(AnimeResource::getUrl('edit', ['record' => $anime, 'relation' => 'related']) . '#content.relationManagerTabs');

        Livewire::withQueryParams(['relation' => 'related'])->test(EditAnime::class, ['record' => $anime->id])
            ->assertSet('activeRelationManager', 'related')
            ->assertSeeHtml('id="content.relationManagerTabs"');
    }

    public function test_search_accepts_mal_id_and_excludes_the_owner_and_other_links(): void
    {
        [$anime, $first, $second, $third] = Anime::factory()->count(4)->create(['title' => 'Спільна назва']);
        $anime->relatedAnime()->attach([$first->id, $second->id], ['relation_type' => AnimeRelationEnum::OTHER]);

        $selector = RelatedAnimeFields::make($anime, $anime->relatedAnime()->findOrFail($first->id))[0];

        $this->assertSame([$first->id, $third->id], array_keys($selector->getSearchResults('Спільна')));
        $this->assertSame([$third->id], array_keys($selector->getSearchResults((string) $third->mal_id)));
    }

    public function test_view_shows_linked_titles_and_a_read_only_list(): void
    {
        $anime = Anime::factory()->create();
        $next = Anime::factory()->create(['title' => 'Далі <script>bad()</script>']);
        $anime->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertOk()
            ->assertSee('Пов’язані аніме (1)')
            ->assertSeeHtml('id="content.relationManagerTabs"')
            ->assertSee('Продовження')
            ->assertSee($next->title)
            ->assertDontSeeHtml('<script>bad()</script>')
            ->assertSeeHtml(AnimeResource::getUrl('view', ['record' => $next]));

        Livewire::test(RelatedAnimeRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => ViewAnime::class])
            ->assertCanSeeTableRecords([$next])
            ->assertActionHidden(TestAction::make('link')->table())
            ->assertActionHidden(TestAction::make('change')->table($next))
            ->assertActionHidden(TestAction::make('unlink')->table($next));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }
}
