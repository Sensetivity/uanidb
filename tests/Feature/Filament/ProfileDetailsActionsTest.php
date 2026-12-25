<?php

namespace Tests\Feature\Filament;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Dto\ProfileDetailsDto;
use App\Enums\AnimeTypeEnum;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Characters\Pages\ViewCharacter;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Episodes\Pages\ViewEpisode;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Jobs\ImportProfileDetailsJob;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\User;
use App\Services\ProfileDetails\ProfileDetailsImporter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileDetailsActionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{class-string<Model>, class-string, class-string}> */
    public static function pageProvider(): array
    {
        return [
            'character' => [Character::class, ListCharacters::class, ViewCharacter::class],
            'episode' => [Episode::class, ListEpisodes::class, ViewEpisode::class],
            'person' => [Person::class, ListPeople::class, ViewPerson::class],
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

    public function test_job_updates_a_person_outside_the_key_staff(): void
    {
        $person = Person::factory()->create();
        $this->mock(AnimeDataProvider::class)->shouldReceive('getPersonDetails')->once()
            ->with($person->mal_id)->andReturn(new ProfileDetailsDto('Біографія'));

        (new ImportProfileDetailsJob($person))->handle($this->app->make(ProfileDetailsImporter::class));

        $this->assertSame('Біографія', $person->refresh()->about);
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
