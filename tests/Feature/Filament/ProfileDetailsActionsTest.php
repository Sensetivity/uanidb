<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\AnimeImport\Jobs\DownloadStudioLogoJob;
use App\Domain\AnimeImport\Jobs\ImportProfileDetailsJob;
use App\Domain\AnimeImport\ProfileDetailsImporter;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\DatePrecisionEnum;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Characters\Pages\ViewCharacter;
use App\Filament\Resources\Episodes\Pages\EditEpisode;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Episodes\Pages\ViewEpisode;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\Studios\Pages\EditStudio;
use App\Filament\Resources\Studios\Pages\ListStudios;
use App\Filament\Resources\Studios\Pages\ViewStudio;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileDetailsActionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{class-string<Model>, class-string}> */
    public static function editPageProvider(): array
    {
        return [
            'character' => [Character::class, EditCharacter::class],
            'episode' => [Episode::class, EditEpisode::class],
            'person' => [Person::class, EditPerson::class],
            'studio' => [Studio::class, EditStudio::class],
        ];
    }

    /** @return array<string, array{class-string<Model>, class-string, class-string}> */
    public static function pageProvider(): array
    {
        return [
            'character' => [Character::class, ListCharacters::class, ViewCharacter::class],
            'episode' => [Episode::class, ListEpisodes::class, ViewEpisode::class],
            'person' => [Person::class, ListPeople::class, ViewPerson::class],
            'studio' => [Studio::class, ListStudios::class, ViewStudio::class],
        ];
    }

    public function test_anime_action_queues_only_its_episodes_with_missing_details(): void
    {
        Bus::fake(ImportProfileDetailsJob::class);
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $missing = Episode::factory()->for($anime)->create(['details_synced_at' => now()]);
        Episode::factory()->for($anime)->create(['synopsis' => 'Є', 'duration' => 24]);
        Episode::factory()->create();
        $movie = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);

        Livewire::test(ListAnimes::class)
            ->assertActionHidden(TestAction::make('import_episode_details')->table($movie))
            ->callAction(TestAction::make('import_episode_details')->table($anime))
            ->assertNotified('Епізодів у черзі — 1');

        Bus::assertDispatchedTimes(ImportProfileDetailsJob::class, 1);
        Bus::assertDispatched(ImportProfileDetailsJob::class, fn (ImportProfileDetailsJob $job): bool => $missing->is($job->record));
    }

    public function test_import_does_not_change_the_precision_of_a_date_entered_by_hand(): void
    {
        Bus::fake(DownloadStudioLogoJob::class);
        $studio = Studio::factory()->create(['established_at' => '2005-03-09']);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getStudioDetails')->once()->andReturn(new ProfileDetailsDto(
            establishedAt: CarbonImmutable::parse('2005-03-01'),
            establishedPrecision: DatePrecisionEnum::Month,
        ));

        (new ImportProfileDetailsJob($studio))->handle($this->app->make(ProfileDetailsImporter::class));

        $this->assertSame('2005-03-09', $studio->refresh()->established_at?->toDateString());
        $this->assertNull($studio->established_precision);
    }

    public function test_job_fills_only_empty_studio_fields(): void
    {
        Bus::fake(DownloadStudioLogoJob::class);
        $studio = Studio::factory()->create(['about' => 'Власний опис']);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getStudioDetails')->once()->with($studio->mal_id)
            ->andReturn(new ProfileDetailsDto(
                about: 'MAL text',
                japaneseName: 'スタジオ',
                establishedAt: CarbonImmutable::parse('2018-03-14'),
                logoUrl: 'https://cdn.myanimelist.net/logo',
                website: 'https://studio.example/',
            ));

        (new ImportProfileDetailsJob($studio))->handle($this->app->make(ProfileDetailsImporter::class));

        $studio->refresh();
        $this->assertSame('Власний опис', $studio->about);
        $this->assertSame('スタジオ', $studio->name_japanese);
        $this->assertSame('https://studio.example/', $studio->website);
        $this->assertSame('2018-03-14', $studio->established_at?->toDateString());
        $this->assertSame('https://cdn.myanimelist.net/logo', $studio->logo_display_url);
        $this->assertNotNull($studio->details_synced_at);
    }

    public function test_job_updates_a_person_outside_the_key_staff(): void
    {
        $person = Person::factory()->create();
        $this->mock(AnimeDataProvider::class)->shouldReceive('getPersonDetails')->once()
            ->with($person->mal_id)->andReturn(new ProfileDetailsDto('Біографія'));

        (new ImportProfileDetailsJob($person))->handle($this->app->make(ProfileDetailsImporter::class));

        $this->assertSame('Біографія', $person->refresh()->about);
    }

    public function test_studio_update_is_queued_from_its_page(): void
    {
        Bus::fake(ImportProfileDetailsJob::class);
        $studio = Studio::factory()->create();
        $manual = Studio::factory()->create(['mal_id' => null]);

        Livewire::test(ViewStudio::class, ['record' => $studio->getKey()])->callAction('updateDetails')->assertNotified();
        Livewire::test(ViewStudio::class, ['record' => $manual->getKey()])->assertActionHidden('updateDetails');

        Bus::assertDispatched(ImportProfileDetailsJob::class, fn (ImportProfileDetailsJob $job): bool => $studio->is($job->record));
    }

    /**
     * @param class-string<Model> $model
     * @param class-string<EditRecord> $editPage
     */
    #[DataProvider('editPageProvider')]
    public function test_update_from_the_edit_page_leaves_the_form_that_will_become_outdated(string $model, string $editPage): void
    {
        Bus::fake(ImportProfileDetailsJob::class);
        $record = $model::factory()->create();
        $manual = $model::factory()->create(['mal_id' => null]);

        Livewire::test($editPage, ['record' => $record->getKey()])
            ->mountAction('updateDetails')
            ->assertMountedActionModalSee('Незбережені зміни у формі пропадуть.')
            ->callMountedAction()
            ->assertNotified()
            ->assertRedirect($editPage::getResource()::getUrl('view', ['record' => $record]));
        Livewire::test($editPage, ['record' => $manual->getKey()])->assertActionHidden('updateDetails');

        Bus::assertDispatchedTimes(ImportProfileDetailsJob::class, 1);
        Bus::assertDispatched(ImportProfileDetailsJob::class, fn (ImportProfileDetailsJob $job): bool => $record->is($job->record));
    }

    /**
     * @param class-string<Model> $model
     * @param class-string $listPage
     * @param class-string $viewPage
     */
    #[DataProvider('pageProvider')]
    public function test_update_is_queued_for_one_or_many_records_with_a_mal_id(string $model, string $listPage, string $viewPage): void
    {
        Bus::fake(ImportProfileDetailsJob::class);
        $record = $model::factory()->create();
        $manual = $model::factory()->create(['mal_id' => null]);

        Livewire::test($viewPage, ['record' => $record->getKey()])
            ->callAction('updateDetails')
            ->assertNotified();
        Livewire::test($viewPage, ['record' => $manual->getKey()])->assertActionHidden('updateDetails');
        Bus::assertDispatchedTimes(ImportProfileDetailsJob::class, 1);

        Livewire::test($listPage)
            ->assertActionVisible(TestAction::make('updateDetails')->table($record))
            ->selectTableRecords([$record, $manual])
            ->callAction(TestAction::make('updateSelectedDetails')->table()->bulk())
            ->assertNotified();
        Bus::assertDispatchedTimes(ImportProfileDetailsJob::class, 2);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }
}
