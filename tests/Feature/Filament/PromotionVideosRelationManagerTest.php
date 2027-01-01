<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\PromotionVideosRelationManager;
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

class PromotionVideosRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedAddresses(): array
    {
        return [
            'another site' => ['https://vimeo.com/123456', 'Вкажіть посилання на відео YouTube.'],
            'same video in another form' => ['https://youtu.be/JxeA37qVwnc', 'Таке відео вже є.'],
        ];
    }

    public function test_edits_the_address_but_not_the_title(): void
    {
        $anime = Anime::factory()->create();
        $video = $anime->promotionVideos()->create(['title' => 'PV 1', 'video_url' => 'https://www.youtube.com/watch?v=JxeA37qVwnc']);

        $this->manager($anime)
            ->callAction(TestAction::make(EditAction::class)->table($video), ['title' => 'Changed', 'video_url' => 'https://www.youtube.com/watch?v=8EJn2-bxYpI'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('promotion_videos', ['id' => $video->id, 'title' => 'PV 1', 'video_id' => '8EJn2-bxYpI', 'is_manual' => true]);
    }

    #[DataProvider('rejectedAddresses')]
    public function test_rejects_an_address(string $url, string $message): void
    {
        $anime = Anime::factory()->create();
        $anime->promotionVideos()->create(['title' => 'PV 1', 'video_url' => 'https://www.youtube.com/watch?v=JxeA37qVwnc']);

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['title' => 'PV 2', 'video_url' => $url])
            ->assertHasFormErrors(['video_url' => $message]);

        $this->assertSame(1, $anime->promotionVideos()->count());
    }

    public function test_saves_a_short_address_the_way_mal_does(): void
    {
        $anime = Anime::factory()->create();

        $this->manager($anime)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['title' => 'PV 1', 'video_url' => 'https://youtu.be/JxeA37qVwnc?t=5'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('promotion_videos', [
            'anime_id' => $anime->id,
            'title' => 'PV 1',
            'video_url' => 'https://www.youtube.com/watch?v=JxeA37qVwnc',
            'video_id' => 'JxeA37qVwnc',
            'is_manual' => true,
        ]);
    }

    public function test_videos_cannot_be_changed_on_the_view_page_or_for_a_deleted_anime(): void
    {
        $anime = Anime::factory()->create();
        $deleted = Anime::factory()->create();
        $deleted->delete();

        foreach ([[$anime, ViewAnime::class], [$deleted, EditAnime::class]] as [$owner, $page]) {
            $video = $owner->promotionVideos()->create(['title' => 'PV 1', 'video_url' => 'https://www.youtube.com/watch?v=JxeA37qVwnc']);

            $this->manager($owner, $page)->assertCanSeeTableRecords([$video])
                ->assertActionHidden(TestAction::make(CreateAction::class)->table())
                ->assertActionHidden(TestAction::make(EditAction::class)->table($video))
                ->assertActionHidden(TestAction::make(DeleteAction::class)->table($video));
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
        return Livewire::test(PromotionVideosRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => $page]);
    }
}
