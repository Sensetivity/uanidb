<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\ExternalLinksRelationManager;
use App\Models\Anime;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExternalLinksRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedAddresses(): array
    {
        return [
            'already added' => ['https://example.com/', 'Таке посилання вже є.'],
            'not a web page' => ['javascript://example.com/%0Aalert(1)', 'Вкажіть повну адресу вебсторінки разом із https.'],
            'site with its own tab' => ['https://anidb.net/anime/23', 'Для AniDB додайте ID у вкладці «ID на сайтах».'],
        ];
    }

    public function test_adds_a_link(): void
    {
        $anime = Anime::factory()->create();

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Official Site', 'url' => 'https://example.com/'])
            ->assertHasNoFormErrors()
            ->assertSee('Офіційний сайт');

        $this->assertDatabaseHas('anime_external_links', ['anime_id' => $anime->id, 'name' => 'Official Site', 'url' => 'https://example.com/', 'is_manual' => true]);
    }

    public function test_edits_the_address_but_not_the_name(): void
    {
        $anime = Anime::factory()->create();
        $link = $anime->externalLinks()->create(['name' => 'Official Site', 'url' => 'https://old.example.com/']);

        $this->manager($anime)
            ->callAction(TestAction::make(EditAction::class)->table($link), ['name' => 'Changed', 'url' => 'https://new.example.com/'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('anime_external_links', ['id' => $link->id, 'name' => 'Official Site', 'url' => 'https://new.example.com/', 'is_manual' => true]);
    }

    public function test_links_cannot_be_changed_on_the_view_page_or_for_a_deleted_anime(): void
    {
        $anime = Anime::factory()->create();
        $deleted = Anime::factory()->create();
        $deleted->delete();

        foreach ([[$anime, ViewAnime::class], [$deleted, EditAnime::class]] as [$owner, $page]) {
            $link = $owner->externalLinks()->create(['name' => 'Official Site', 'url' => 'https://example.com/']);

            $this->manager($owner, $page)->assertCanSeeTableRecords([$link])
                ->assertActionHidden(TestAction::make(CreateAction::class)->table())
                ->assertActionHidden(TestAction::make(EditAction::class)->table($link))
                ->assertActionHidden(TestAction::make(DeleteAction::class)->table($link));
        }
    }

    #[DataProvider('rejectedAddresses')]
    public function test_rejects_an_address(string $url, string $message): void
    {
        $anime = Anime::factory()->create();
        $anime->externalLinks()->create(['name' => 'Official Site', 'url' => 'https://example.com/']);

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Another', 'url' => $url])
            ->assertHasFormErrors(['url' => $message]);

        $this->assertSame(1, $anime->externalLinks()->count());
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
        return Livewire::test(ExternalLinksRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => $page]);
    }
}
