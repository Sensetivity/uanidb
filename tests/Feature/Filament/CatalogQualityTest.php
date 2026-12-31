<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\FillMissingAnimeDataJob;
use App\Domain\AnimeImport\Jobs\ImportAniDbTitlesJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Catalog\Quality\Actions\ResolveCatalogIssueAction;
use App\Domain\Catalog\Quality\Queries\CatalogIssuesQuery;
use App\Domain\Localization\Jobs\TranslateAnimeJob;
use App\Domain\Localization\TranslationService;
use App\Filament\Pages\CatalogQuality;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Models\Anime;
use App\Models\Episode;
use App\Models\ImportLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class CatalogQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_airing_and_popular_anime_come_first_until_another_column_is_chosen(): void
    {
        $create = fn (string $title, AnimeStatusEnum $status, ?int $rank): Anime => Anime::factory()->recentlySynced()
            ->create(['title' => $title, 'status' => $status, 'popularity' => $rank]);
        $unranked = $create('A', AnimeStatusEnum::FINISHED, null);
        $popular = $create('B', AnimeStatusEnum::FINISHED, 1);
        $airing = $create('C', AnimeStatusEnum::AIRING, 900);
        $airingPopular = $create('D', AnimeStatusEnum::AIRING, 50);
        $obscure = $create('E', AnimeStatusEnum::NOT_YET_AIRED, 20000);

        Livewire::test(CatalogQuality::class)
            ->set('issue', CatalogIssueEnum::Genres->value)
            ->assertCanSeeTableRecords([$airingPopular, $airing, $popular, $obscure, $unranked], inOrder: true)
            ->sortTable('title')
            ->assertCanSeeTableRecords([$unranked, $popular, $airing, $airingPopular, $obscure], inOrder: true);
    }

    public function test_anime_not_filled_from_mal_is_only_among_the_cards_to_import(): void
    {
        $basic = Anime::factory()->neverSynced()->airing()->create([
            'type' => AnimeTypeEnum::TV,
            'source_image_url' => 'https://cdn.myanimelist.net/images/anime/1/1.jpg',
            'episode_count' => 12,
            'synopsis' => 'Original',
        ]);
        $failed = Anime::factory()->neverSynced()->create(['failed_sync_count' => 1]);

        foreach (CatalogIssueEnum::cases() as $issue) {
            $expected = match ($issue) {
                CatalogIssueEnum::Placeholder => [$basic->id, $failed->id],
                CatalogIssueEnum::FailedSync => [$failed->id],
                default => [],
            };

            $this->assertSame($expected, Anime::query()->withCatalogIssue($issue)->orderBy('animes.id')->pluck('animes.id')->all(), $issue->value);
        }
    }

    public function test_anime_without_a_mal_id_stays_among_the_cards_to_complete(): void
    {
        $manual = Anime::factory()->neverSynced()->create(['mal_id' => 0]);

        $this->assertTrue(Anime::query()->withCatalogIssue(CatalogIssueEnum::Synopsis)->sole()->is($manual));
        $this->assertFalse(Anime::query()->withCatalogIssue(CatalogIssueEnum::Placeholder)->exists());
    }

    public function test_episode_filter_excludes_movies_and_upcoming_anime_but_keeps_single_episode_series(): void
    {
        Bus::fake(FillMissingAnimeDataJob::class);
        $movie = Anime::factory()->recentlySynced()->create([
            'mal_id' => 65096,
            'type' => AnimeTypeEnum::MOVIE,
            'status' => AnimeStatusEnum::FINISHED,
            'episode_count' => 1,
        ]);
        $missing = Anime::factory()->recentlySynced()->airing()->create(['type' => AnimeTypeEnum::TV, 'episode_count' => 1, 'mal_id' => 1]);
        $upcoming = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::NOT_YET_AIRED, 'mal_id' => 2]);
        $loaded = Anime::factory()->recentlySynced()->airing()->create(['type' => AnimeTypeEnum::TV, 'mal_id' => 3]);
        Episode::factory()->for($loaded)->create();

        $page = Livewire::test(CatalogQuality::class)
            ->set('issue', CatalogIssueEnum::Episodes->value)
            ->assertCanSeeTableRecords([$missing])
            ->assertCanNotSeeTableRecords([$movie, $upcoming, $loaded]);
        $this->assertSame(1, $page->instance()->issueCounts()['episodes']);
        $page->callAction(TestAction::make('fill')->table($missing))
            ->assertNotified();

        Bus::assertDispatchedTimes(FillMissingAnimeDataJob::class, 1);
        Livewire::test(ListImportLogs::class)->assertSee('Імпортувати епізоди');
    }

    public function test_exhausted_queue_attempts_release_the_card_for_another_import(): void
    {
        Bus::fake(FillMissingAnimeDataJob::class)->serializeAndRestore();
        $anime = Anime::factory()->recentlySynced()->create();
        $page = Livewire::test(CatalogQuality::class)->set('issue', 'genres')
            ->callAction(TestAction::make('fill')->table($anime));

        Bus::dispatched(FillMissingAnimeDataJob::class)->sole()->failed(new RuntimeException('Queue timeout'));

        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $page->callAction('refresh')->assertActionEnabled(TestAction::make('fill')->table($anime));
    }

    public function test_failed_sync_list_supports_alternative_titles_and_individual_review(): void
    {
        $anime = Anime::factory()->failedSync()->create();
        $anime->titles()->create(['title' => 'Сад слів', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Manual]);
        $other = Anime::factory()->failedSync()->create();
        $healthy = Anime::factory()->recentlySynced()->create();

        Livewire::test(CatalogQuality::class)
            ->set('issue', CatalogIssueEnum::FailedSync->value)
            ->assertCanSeeTableRecords([$anime, $other])
            ->assertCanNotSeeTableRecords([$healthy])
            ->assertActionHidden(TestAction::make('fillSelected')->table()->bulk())
            ->assertActionVisible(TestAction::make('reimport')->table($anime))
            ->searchTable('Сад слів')
            ->assertCanSeeTableRecords([$anime])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_interrupted_import_does_not_block_the_card_forever(): void
    {
        $interrupted = Anime::factory()->recentlySynced()->create();
        $running = Anime::factory()->recentlySynced()->create();
        $pending = Anime::factory()->recentlySynced()->create();
        ImportLog::factory()->pending()->create(['anime_id' => $pending->id, 'mal_id' => null]);
        ImportLog::factory()->running()->create(['mal_id' => $interrupted->mal_id, 'started_at' => now()->subHours(2)]);
        ImportLog::factory()->running()->create(['mal_id' => $running->mal_id]);

        Livewire::test(CatalogQuality::class)
            ->set('issue', CatalogIssueEnum::Genres->value)
            ->assertActionEnabled(TestAction::make('fill')->table($interrupted))
            ->assertActionDisabled(TestAction::make('fill')->table($pending))
            ->assertActionDisabled(TestAction::make('fill')->table($running));
    }

    public function test_missing_data_excludes_only_active_anime_awaiting_mal_when_including_trashed_records(): void
    {
        Anime::factory()->neverSynced()->create();
        $deleted = Anime::factory()->neverSynced()->trashed()->create();
        $manual = Anime::factory()->neverSynced()->create(['mal_id' => -1]);
        $synced = Anime::factory()->recentlySynced()->create();

        $missing = Anime::query()->withCatalogIssue(CatalogIssueEnum::Genres)->orderBy('id');

        $this->assertSame([$manual->id, $synced->id], $missing->pluck('id')->all());
        $this->assertSame([$deleted->id, $manual->id, $synced->id], $missing->withTrashed()->pluck('id')->all());
    }

    public function test_only_incomplete_related_cards_are_selected_for_full_import(): void
    {
        Bus::fake(ImportAnimeJob::class);
        $parent = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::UNKNOWN]);
        $cards = Anime::factory()->neverSynced()->count(2)->create(['type' => AnimeTypeEnum::UNKNOWN]);
        $parent->relatedAnime()->attach($cards, ['relation_type' => AnimeRelationEnum::SEQUEL->value]);

        $page = Livewire::test(CatalogQuality::class)
            ->assertOk()
            ->assertCanSeeTableRecords($cards)
            ->assertCanNotSeeTableRecords([$parent]);
        $this->assertSame(2, $page->instance()->issueCounts()['placeholders']);
        $page->selectTableRecords($cards)
            ->callAction(TestAction::make('fillSelected')->table()->bulk())
            ->assertNotified();

        Bus::assertDispatchedTimes(ImportAnimeJob::class, 2);
        $logs = ImportLog::query()->get();
        $this->assertEqualsCanonicalizing($cards->modelKeys(), $logs->pluck('anime_id')->all());
        $this->assertCount(1, $logs->pluck('metadata.run_id')->unique());
        $page->set('issue', CatalogIssueEnum::Poster->value)
            ->assertCanSeeTableRecords([$parent])
            ->assertCanNotSeeTableRecords($cards);
    }

    public function test_quality_page_is_only_available_to_administrators(): void
    {
        $this->get(CatalogQuality::getUrl())->assertOk()->assertSee('Центр якості');
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(CatalogQuality::getUrl())->assertForbidden();
    }

    public function test_resolution_rechecks_eligibility_and_skips_failures(): void
    {
        Bus::fake();
        $anime = Anime::factory()->failedSync()->create(['synopsis' => null]);
        $resolver = app(ResolveCatalogIssueAction::class);
        $ids = [$anime->id];
        $anime->update(['synopsis' => 'Manual']);

        $this->assertSame(0, $resolver->handle(CatalogIssueEnum::Synopsis, $ids));
        $this->assertSame(0, $resolver->handle(CatalogIssueEnum::FailedSync, $ids));
        $this->assertSame(0, $resolver->handle(CatalogIssueEnum::UkrainianTitle, $ids));
        $this->assertDatabaseCount(ImportLog::class, 0);
        Bus::assertNothingDispatched();
    }

    public function test_translation_only_includes_missing_translations_with_a_source(): void
    {
        Bus::fake(TranslateAnimeJob::class);
        $ready = Anime::factory()->recentlySynced()->create(['synopsis' => 'Original']);
        $translated = Anime::factory()->recentlySynced()->create(['synopsis' => 'Original', 'synopsis_uk' => 'Переклад']);
        $empty = Anime::factory()->recentlySynced()->create(['synopsis' => ' ']);
        $deleted = Anime::factory()->recentlySynced()->trashed()->create(['synopsis' => 'Original']);

        Livewire::withQueryParams(['issue' => 'translations'])->test(CatalogQuality::class)
            ->assertCanSeeTableRecords([$ready])
            ->assertCanNotSeeTableRecords([$translated, $empty, $deleted])
            ->callAction(TestAction::make('fill')->table($ready))
            ->assertNotified();

        Bus::assertDispatchedTimes(TranslateAnimeJob::class, 1);
    }

    public function test_ukrainian_title_import_explains_why_it_is_unavailable(): void
    {
        $unmapped = Anime::factory()->recentlySynced()->create();
        [$shared] = Anime::factory()->recentlySynced()->withExternalId(AnimeExternalSiteEnum::AniDb, '23')->count(2)->create();
        $own = Anime::factory()->recentlySynced()->withExternalId(AnimeExternalSiteEnum::AniDb, '24')->create();
        $issues = app(CatalogIssuesQuery::class);

        $this->assertSame('Немає AniDB ID', $issues->blockedReason(CatalogIssueEnum::UkrainianTitle, $unmapped));
        $this->assertSame('AniDB ID спільний для кількох аніме', $issues->blockedReason(CatalogIssueEnum::UkrainianTitle, $shared));
        $this->assertNull($issues->blockedReason(CatalogIssueEnum::UkrainianTitle, $own));
        $this->assertNull($issues->blockedReason(CatalogIssueEnum::Synopsis, $shared));
    }

    public function test_ukrainian_title_import_skips_missing_mappings_and_prevents_duplicate_submissions(): void
    {
        Bus::fake(ImportAniDbTitlesJob::class);
        $ready = Anime::factory()->recentlySynced()->withExternalId(AnimeExternalSiteEnum::AniDb, '123')->create();
        $unmapped = Anime::factory()->recentlySynced()->create();
        $translated = Anime::factory()->recentlySynced()->create();
        $translated->titles()->create(['title' => 'Мандрівка', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Manual]);

        Livewire::test(CatalogQuality::class)
            ->set('issue', CatalogIssueEnum::UkrainianTitle->value)
            ->assertCanSeeTableRecords([$ready, $unmapped])
            ->assertCanNotSeeTableRecords([$translated])
            ->assertActionDisabled(TestAction::make('fill')->table($unmapped))
            ->selectTableRecords([$ready, $unmapped])
            ->callAction(TestAction::make('fillSelected')->table()->bulk())
            ->assertNotified()
            ->assertActionDisabled(TestAction::make('fill')->table($ready));

        Bus::assertDispatchedTimes(ImportAniDbTitlesJob::class, 1);
        $this->assertSame($ready->id, ImportLog::query()->sole()->anime_id);
    }

    public function test_unavailable_translation_and_title_do_not_show_as_completed(): void
    {
        $anime = Anime::factory()->recentlySynced()->withExternalId(AnimeExternalSiteEnum::AniDb, '7')->create(['synopsis' => 'Original']);
        $this->mock(ImportAnimeTitlesAction::class)->shouldReceive('handle')->once()->andReturn(0);
        $this->mock(TranslationService::class)->shouldReceive('translateAnimeSynopsis')->once()->andReturnFalse();

        Livewire::test(CatalogQuality::class)
            ->set('issue', 'uk_titles')
            ->callAction(TestAction::make('fill')->table($anime))
            ->set('issue', 'translations')
            ->callAction(TestAction::make('fill')->table($anime));

        $this->assertSame(2, ImportLog::query()->where('status', ImportStatusEnum::Failed)->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }
}
