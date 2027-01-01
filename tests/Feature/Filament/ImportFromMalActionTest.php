<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Filament\Actions\BatchImportFromMalAction;
use App\Filament\Actions\ImportFromMalAction;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ImportFromMalActionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    /** @return array<string, array{string}> */
    public static function malInputs(): array
    {
        return [
            'id' => ['52991'],
            'id with spaces' => [' 52991 '],
            'full address' => ['https://myanimelist.net/anime/52991/Sousou_no_Frieren'],
            'address without title' => ['https://myanimelist.net/anime/52991'],
            'address of a tab with a query' => ['https://myanimelist.net/anime/52991/Sousou_no_Frieren/episode?offset=100#top'],
            'address without scheme' => ['www.myanimelist.net/anime/52991/'],
            'old address' => ['https://myanimelist.net/anime.php?id=52991'],
        ];
    }

    public function test_anime_page_queues_an_update_and_tracks_it_before_the_worker_starts(): void
    {
        Bus::fake(ImportAnimeJob::class);
        $anime = Anime::factory()->create();

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertActionHasUrl('importHistory', ImportLogResource::getUrl('index', ['malId' => $anime->mal_id]))
            ->callAction('reimport')
            ->assertNotified('Оновлення з MAL поставлено в чергу');

        Bus::assertDispatched(ImportAnimeJob::class);
        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Pending, $log->status);
        $this->assertSame($anime->id, $log->anime_id);
        $this->assertSame($anime->mal_id, $log->mal_id);
        $this->assertSame($this->admin->id, $log->user_id);
    }

    public function test_anime_update_from_the_edit_page_leaves_the_form_that_will_become_outdated(): void
    {
        Bus::fake(ImportAnimeJob::class);
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->mountAction('reimport')
            ->assertMountedActionModalSee('Імпорт може перезаписати ручні правки. Незбережені зміни у формі пропадуть.')
            ->callMountedAction()
            ->assertNotified('Оновлення з MAL поставлено в чергу')
            ->assertRedirect(AnimeResource::getUrl('view', ['record' => $anime]));

        Bus::assertDispatched(ImportAnimeJob::class);
    }

    public function test_batch_import_accepts_addresses_and_reports_unrecognized_entries(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => "https://myanimelist.net/anime/52991/Sousou_no_Frieren\n5114, 52991\r\nhttps://myanimelist.net/manga/2 <b>abc</b>"])
            ->assertNotified(
                Notification::make()
                    ->title('Не розпізнано й пропущено: 2')
                    ->body('https://myanimelist.net/manga/2<br>&lt;b&gt;abc&lt;/b&gt;')
                    ->warning()
                    ->persistent(),
            );

        $this->assertEqualsCanonicalizing([52991, 5114], ImportLog::query()->pluck('mal_id')->all());
    }

    public function test_batch_import_action_is_visible(): void
    {
        Livewire::test(ListAnimes::class)
            ->assertActionVisible('batch_import_from_mal');
    }

    public function test_batch_import_deduplicates_ids(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '1, 1, 5'])
            ->assertNotified();

        Bus::assertDispatchedTimes(ImportAnimeJob::class, 2);
    }

    public function test_batch_import_dispatches_jobs_for_valid_ids(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '1, 5, 21'])
            ->assertNotified();

        Bus::assertDispatchedTimes(ImportAnimeJob::class, 3);
    }

    public function test_batch_import_filters_invalid_keeps_valid(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '1, abc, 5, -1, 2.5, 1e3, 4294967296'])
            ->assertNotified();

        Bus::assertDispatchedTimes(ImportAnimeJob::class, 2);
    }

    public function test_batch_import_requires_mal_ids(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => null])
            ->assertHasFormErrors(['mal_ids' => 'required']);

        Bus::assertNotDispatched(ImportAnimeJob::class);
    }

    public function test_batch_import_shows_error_for_all_invalid_ids(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => 'abc, -1, 0'])
            ->assertNotified('Не знайдено жодного MAL ID чи посилання на аніме')
            ->assertActionMounted(BatchImportFromMalAction::class);

        Bus::assertNotDispatched(ImportAnimeJob::class);
    }

    public function test_batch_progress_excludes_other_runs_even_for_the_same_anime(): void
    {
        Bus::fake(ImportAnimeJob::class);
        $list = Livewire::test(ListAnimes::class)
            ->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '1, 5, 5']);
        $batch = ImportLog::query()->get();
        $this->assertCount(2, $batch);
        $run = $batch->first()->metadata['run_id'];
        Livewire::test(ListImportLogs::class)
            ->assertActionHasUrl(TestAction::make('progress')->table($batch->first()), ImportLogResource::getUrl('index', ['run' => $run]));
        $list->callAction(ImportFromMalAction::class, data: ['mal_id' => 1])
            ->assertNotified('Поставлено в чергу — 0. Пропущено — 1.');
        $this->assertDatabaseCount(ImportLog::class, 2);
        $batch->firstWhere('mal_id', 1)->markAsCompleted();
        $list->callAction(ImportFromMalAction::class, data: ['mal_id' => 1]);
        $other = ImportLog::query()->latest('id')->firstOrFail();
        $this->assertNotSame($run, $other->metadata['run_id']);

        Livewire::withQueryParams(['run' => $run])->test(ListImportLogs::class)
            ->assertCanSeeTableRecords($batch)
            ->assertCanNotSeeTableRecords([$other])
            ->assertSee('Очікує');
    }

    public function test_batch_reports_active_imports_without_submitting_duplicates(): void
    {
        Bus::fake(ImportAnimeJob::class);
        $page = Livewire::test(ListAnimes::class);
        $page->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '42']);
        $page->callAction(BatchImportFromMalAction::class, data: ['mal_ids' => '42, 43'])
            ->assertNotified('Поставлено в чергу — 1. Пропущено — 1.');
        Bus::assertDispatchedTimes(ImportAnimeJob::class, 2);
        $this->assertDatabaseCount(ImportLog::class, 2);
    }

    public function test_dispatch_failure_is_reported_in_the_journal_and_notification(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));

        Livewire::test(ListAnimes::class)
            ->callAction(ImportFromMalAction::class, data: ['mal_id' => 42])
            ->assertNotified('Не всі завдання вдалося запустити');

        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Failed, $log->status);
        Livewire::withQueryParams(['run' => $log->metadata['run_id']])->test(ListImportLogs::class)
            ->assertSee('Не вдалося поставити завдання в чергу.');
    }

    public function test_episode_update_is_visible_in_the_anime_import_history(): void
    {
        Bus::fake(ImportEpisodesJob::class);
        $anime = Anime::factory()->create(['mal_id' => 42, 'type' => AnimeTypeEnum::TV]);
        $other = ImportLog::factory()->create(['mal_id' => 142]);

        Livewire::test(ListAnimes::class)
            ->callAction(TestAction::make('reimport_episodes')->table($anime))
            ->assertNotified();

        Bus::assertDispatched(ImportEpisodesJob::class);
        Livewire::withQueryParams(['malId' => 42])->test(ListImportLogs::class)
            ->assertCanSeeTableRecords([ImportLog::query()->where('mal_id', 42)->sole()])
            ->assertCanNotSeeTableRecords([$other]);
    }

    #[DataProvider('malInputs')]
    public function test_import_from_mal_accepts_an_id_or_an_anime_page_address(string $input): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(ImportFromMalAction::class, data: ['mal_id' => $input])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame(52991, ImportLog::query()->sole()->mal_id);
    }

    public function test_import_from_mal_action_is_visible(): void
    {
        Livewire::test(ListAnimes::class)
            ->assertActionVisible('import_from_mal');
    }

    public function test_import_from_mal_dispatches_job(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(ImportFromMalAction::class, data: ['mal_id' => 12345])
            ->assertNotified();

        Bus::assertDispatched(ImportAnimeJob::class);
    }

    #[DataProvider('unusableMalInputs')]
    public function test_import_from_mal_rejects_input_without_an_anime_id(string $input): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(ImportFromMalAction::class, data: ['mal_id' => $input])
            ->assertHasFormErrors(['mal_id']);

        Bus::assertNotDispatched(ImportAnimeJob::class);
    }

    public function test_import_from_mal_requires_mal_id(): void
    {
        Bus::fake(ImportAnimeJob::class);

        Livewire::test(ListAnimes::class)
            ->callAction(ImportFromMalAction::class, data: ['mal_id' => null])
            ->assertHasFormErrors(['mal_id' => 'required']);

        Bus::assertNotDispatched(ImportAnimeJob::class);
    }

    public function test_list_update_forces_a_refresh_of_existing_data(): void
    {
        Bus::fake([ImportEpisodesJob::class]);
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $this->mock(AnimeImportService::class)
            ->shouldReceive('importBaseAnimeByMalId')->once()->with($anime->mal_id, true)->andReturn($anime);

        Livewire::test(ListAnimes::class)
            ->callAction(TestAction::make('reimport')->table($anime))
            ->assertNotified('Оновлення з MAL поставлено в чергу');

        Bus::assertDispatched(ImportEpisodesJob::class);
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);
    }

    public function test_movies_have_no_episode_import_actions(): void
    {
        $movie = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);

        Livewire::test(ListAnimes::class)
            ->assertActionHidden(TestAction::make('reimport_episodes')->table($movie))
            ->assertActionHidden(TestAction::make('import_anidb_episode_titles')->table($movie))
            ->assertActionVisible(TestAction::make('reimport')->table($movie));
    }

    /** @return array<string, array{string}> */
    public static function unusableMalInputs(): array
    {
        return [
            'text' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'fraction' => ['2.5'],
            'too large' => ['4294967296'],
            'manga address' => ['https://myanimelist.net/manga/126287/Sousou_no_Frieren'],
            'character address' => ['https://myanimelist.net/character/184947/Frieren'],
            'season address' => ['https://myanimelist.net/anime/season/2023/fall'],
            'other site' => ['https://example.com/myanimelist.net/anime/52991'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
