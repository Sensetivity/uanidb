<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\TitlesRelationManager;
use App\Models\Anime;
use App\Models\AnimeTitle;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class TitlesRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_adds_a_ukrainian_synonym_by_default(): void
    {
        $anime = Anime::factory()->create();

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['title' => ' Саікано '])
            ->assertHasNoFormErrors();

        $title = $anime->titles()->sole();
        $this->assertSame(['Саікано', 'uk', AnimeTitleTypeEnum::Syn], [$title->title, $title->language, $title->source]);
    }

    public function test_deletes_only_the_chosen_title(): void
    {
        $anime = Anime::factory()->create();
        $wrong = $this->title($anime, 'Саікаку');
        $right = $this->title($anime, 'Саікано');

        $this->manager($anime)->callAction(TestAction::make(DeleteAction::class)->table($wrong));

        $this->assertModelMissing($wrong);
        $this->assertModelExists($right);
    }

    public function test_edited_mal_title_stops_belonging_to_the_import(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Saikano', 'en', AnimeTitleTypeEnum::Jikan);

        $this->manager($anime)
            ->callAction(TestAction::make(EditAction::class)->table($title), ['title' => 'She, the Ultimate Weapon'])
            ->assertHasNoFormErrors();

        $title->refresh();
        $this->assertSame(['She, the Ultimate Weapon', 'en', AnimeTitleTypeEnum::Syn], [$title->title, $title->language, $title->source]);
    }

    public function test_edits_a_title_without_changing_its_type(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Ерго проксі', type: AnimeTitleTypeEnum::Official);

        $this->manager($anime)
            ->callAction(TestAction::make(EditAction::class)->table($title), ['title' => 'Ерґо Проксі'])
            ->assertHasNoFormErrors();

        $title->refresh();
        $this->assertSame(['Ерґо Проксі', AnimeTitleTypeEnum::Official], [$title->title, $title->source]);
    }

    public function test_marks_and_unmarks_the_primary_title(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Ворота Штейна');
        $make = TestAction::make('makePrimary')->table($title);
        $clear = TestAction::make('clearPrimary')->table($title);

        $manager = $this->manager($anime)
            ->assertDontSee('Головна')
            ->assertActionHidden($clear)
            ->callAction($make)
            ->assertSee('Головна')
            ->assertActionHidden($make);

        $this->assertTrue($title->refresh()->is_primary);

        $manager->callAction($clear)->assertDontSee('Головна')->assertActionVisible($make);

        $this->assertFalse($title->refresh()->is_primary);
    }

    public function test_only_a_ukrainian_title_can_be_marked(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Monster', 'en');

        $this->manager($anime)->assertActionHidden(TestAction::make('makePrimary')->table($title));
    }

    public function test_rejects_a_repeated_title_only_within_one_anime(): void
    {
        [$anime, $other] = Anime::factory()->count(2)->create();
        $this->title($anime, 'Берсерк');

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['title' => 'Берсерк'])
            ->assertHasFormErrors(['title' => 'Така назва вже є. Великі й малі літери, а також «г» і «ґ» вважаються однаковими.']);
        $this->manager($other)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['title' => 'Берсерк'])
            ->assertHasNoFormErrors();

        $this->assertSame([1, 1], [$anime->titles()->count(), $other->titles()->count()]);
    }

    public function test_shows_ukrainian_titles_first_and_filters_by_language(): void
    {
        $anime = Anime::factory()->create();
        $english = $this->title($anime, 'Monster', 'en', AnimeTitleTypeEnum::Jikan);
        $ukrainian = $this->title($anime, 'Монстр');

        $this->manager($anime)
            ->assertCanSeeTableRecords([$ukrainian, $english], inOrder: true)
            ->assertSee(['Українська', 'Англійська', 'Синонім', 'MAL'])
            ->filterTable('language', 'en')
            ->assertCanSeeTableRecords([$english])
            ->assertCanNotSeeTableRecords([$ukrainian]);
    }

    public function test_titles_cannot_be_changed_on_the_view_page_or_for_a_deleted_anime(): void
    {
        $anime = Anime::factory()->create();
        $title = $this->title($anime, 'Монстр');
        $deleted = Anime::factory()->create();
        $deletedTitle = $this->title($deleted, 'Нана');
        $deleted->delete();

        foreach ([[$this->manager($anime, ViewAnime::class), $title], [$this->manager($deleted), $deletedTitle]] as [$manager, $record]) {
            $manager->assertCanSeeTableRecords([$record])
                ->assertActionHidden(TestAction::make(CreateAction::class)->table())
                ->assertActionHidden(TestAction::make(EditAction::class)->table($record))
                ->assertActionHidden(TestAction::make('makePrimary')->table($record))
                ->assertActionHidden(TestAction::make(DeleteAction::class)->table($record));
        }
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
        return Livewire::test(TitlesRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => $page]);
    }

    private function title(Anime $anime, string $title, string $language = 'uk', AnimeTitleTypeEnum $type = AnimeTitleTypeEnum::Syn): AnimeTitle
    {
        return $anime->titles()->create(['title' => $title, 'language' => $language, 'source' => $type]);
    }
}
