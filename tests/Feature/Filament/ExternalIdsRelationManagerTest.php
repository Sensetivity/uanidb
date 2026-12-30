<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\ExternalIdsRelationManager;
use App\Models\Anime;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ExternalIdsRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_added_id_belongs_to_a_person(): void
    {
        $anime = Anime::factory()->create();

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['site' => AnimeExternalSiteEnum::AniDb, 'external_id' => ' 23 '])
            ->assertHasNoFormErrors();

        $id = $anime->externalIds()->sole();
        $this->assertSame([AnimeExternalSiteEnum::AniDb, '23', ExternalIdSourceEnum::Manual], [$id->site, $id->external_id, $id->source]);
    }

    public function test_deletes_only_the_chosen_id(): void
    {
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '1')
            ->withExternalId(AnimeExternalSiteEnum::Kitsu, '2')
            ->create();
        [$wrong, $right] = $anime->externalIds()->orderBy('id')->get()->all();

        $this->manager($anime)->callAction(TestAction::make(DeleteAction::class)->table($wrong));

        $this->assertModelMissing($wrong);
        $this->assertModelExists($right);
    }

    public function test_edited_mal_id_stops_belonging_to_the_import(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $id = $anime->externalIds()->sole();

        $this->manager($anime)
            ->callAction(TestAction::make(EditAction::class)->table($id), ['external_id' => '2'])
            ->assertHasNoFormErrors();

        $id->refresh();
        $this->assertSame(['2', ExternalIdSourceEnum::Manual], [$id->external_id, $id->source]);
    }

    public function test_ids_cannot_be_changed_on_the_view_page_or_for_a_deleted_anime(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '1')->create();
        $deleted = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '2')->create();
        $deleted->delete();

        foreach ([[$anime, ViewAnime::class], [$deleted, EditAnime::class]] as [$owner, $page]) {
            $id = $owner->externalIds()->sole();

            $this->manager($owner, $page)->assertCanSeeTableRecords([$id])
                ->assertActionHidden(TestAction::make(CreateAction::class)->table())
                ->assertActionHidden(TestAction::make(EditAction::class)->table($id))
                ->assertActionHidden(TestAction::make(DeleteAction::class)->table($id));
        }
    }

    public function test_rejects_a_repeated_id_only_within_one_anime_and_site(): void
    {
        $anime = Anime::factory()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->create();
        $other = Anime::factory()->create();
        $repeated = ['site' => AnimeExternalSiteEnum::AniDb, 'external_id' => '23'];

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), $repeated)
            ->assertHasFormErrors(['external_id' => 'Цей ID для цього сайту вже є.']);
        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['site' => AnimeExternalSiteEnum::Kitsu, 'external_id' => '23'])
            ->assertHasNoFormErrors();
        $this->manager($other)
            ->callAction(TestAction::make(CreateAction::class)->table(), $repeated)
            ->assertHasNoFormErrors();

        $this->assertSame([2, 1], [$anime->externalIds()->count(), $other->externalIds()->count()]);
    }

    public function test_requires_a_number_on_every_site_except_anime_planet(): void
    {
        $anime = Anime::factory()->create();

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['site' => AnimeExternalSiteEnum::AniDb, 'external_id' => 'https://anidb.net/anime/23'])
            ->assertHasFormErrors(['external_id' => 'Вкажіть лише ID, а не всю адресу. Це число, а для Anime-Planet - остання частина адреси.']);
        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['site' => AnimeExternalSiteEnum::AnimePlanet, 'external_id' => 'death-note'])
            ->assertHasNoFormErrors();

        $this->assertSame('death-note', $anime->externalIds()->sole()->external_id);
    }

    public function test_shows_where_each_id_came_from_and_links_to_the_site(): void
    {
        $anime = Anime::factory()
            ->withExternalId(AnimeExternalSiteEnum::Kitsu, '1376', ExternalIdSourceEnum::File)
            ->withExternalId(AnimeExternalSiteEnum::AniDb, '4563')
            ->create();

        $this->manager($anime)
            ->assertCanSeeTableRecords($anime->externalIds()->get())
            ->assertSee(['Kitsu', '1376', 'Файл', 'AniDB', '4563', 'MAL'])
            ->assertSeeHtml('https://kitsu.app/anime/1376');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param class-string $page
     */
    private function manager(Anime $anime, string $page = EditAnime::class): Testable
    {
        return Livewire::test(ExternalIdsRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => $page]);
    }
}
