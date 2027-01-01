<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\AnimeImport\ProfileDetailsImporter;
use App\Domain\Watchlist\Enums\WatchlistStatusEnum;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Animes\RelationManagers\GenresRelationManager;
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
use App\Models\Genre;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use App\Models\UserAnimeList;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LastChangeTest extends TestCase
{
    use RefreshDatabase;

    private const string CHANGED_AT = '2026-12-31 22:30:00';
    private const string CHANGED_AT_IN_KYIV = '01.01.2027 00:30';

    /** @return array<string, array{class-string<Model>, class-string, class-string, class-string}> */
    public static function pageProvider(): array
    {
        return [
            'anime' => [Anime::class, ListAnimes::class, ViewAnime::class, EditAnime::class],
            'character' => [Character::class, ListCharacters::class, ViewCharacter::class, EditCharacter::class],
            'episode' => [Episode::class, ListEpisodes::class, ViewEpisode::class, EditEpisode::class],
            'person' => [Person::class, ListPeople::class, ViewPerson::class, EditPerson::class],
            'studio' => [Studio::class, ListStudios::class, ViewStudio::class, EditStudio::class],
        ];
    }

    public function test_adding_an_anime_to_a_personal_list_is_not_a_change(): void
    {
        $anime = Anime::factory()->create(['updated_at' => self::CHANGED_AT]);

        UserAnimeList::factory()->for($anime)->create(['status' => WatchlistStatusEnum::WATCHING]);

        $this->assertSame(self::CHANGED_AT, $anime->refresh()->updated_at?->toDateTimeString());
    }

    public function test_change_in_a_tab_counts_as_a_change_of_the_record(): void
    {
        $this->freezeSecond();
        $anime = Anime::factory()->create(['updated_at' => self::CHANGED_AT]);
        $genre = Genre::factory()->create();
        $anime->genres()->attach($genre);

        Livewire::test(GenresRelationManager::class, ['ownerRecord' => $anime, 'pageClass' => EditAnime::class])
            ->callAction(TestAction::make(DetachAction::class)->table($genre))
            ->assertDispatched('record-changed');

        $this->assertSame(now()->toDateTimeString(), $anime->refresh()->updated_at?->toDateTimeString());
    }

    /**
     * @param class-string<Model> $model
     * @param class-string $listPage
     * @param class-string $viewPage
     * @param class-string $editPage
     */
    #[DataProvider('pageProvider')]
    public function test_last_change_is_shown_in_kyiv_time(string $model, string $listPage, string $viewPage, string $editPage): void
    {
        $record = $model::factory()->create(['updated_at' => self::CHANGED_AT]);

        Livewire::test($listPage)->assertTableColumnFormattedStateSet('updated_at', self::CHANGED_AT_IN_KYIV, $record);
        Livewire::test($viewPage, ['record' => $record->getKey()])->assertSee('Остання зміна: ' . self::CHANGED_AT_IN_KYIV);
        Livewire::test($editPage, ['record' => $record->getKey()])->assertSee('Остання зміна: ' . self::CHANGED_AT_IN_KYIV);
    }

    public function test_mal_update_is_a_change_only_when_it_brings_new_data(): void
    {
        $this->freezeSecond();
        $person = Person::factory()->create(['about' => 'Є', 'updated_at' => self::CHANGED_AT]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getPersonDetails')->twice()
            ->andReturn(new ProfileDetailsDto('MAL'), new ProfileDetailsDto('MAL', japaneseName: '名前'));
        $importer = $this->app->make(ProfileDetailsImporter::class);
        $person->update(['japanese_name' => null]);
        Person::query()->toBase()->update(['updated_at' => self::CHANGED_AT]);

        $importer->import($person->refresh());
        $this->assertSame(self::CHANGED_AT, $person->refresh()->updated_at?->toDateTimeString());
        $this->assertNotNull($person->details_synced_at);

        $importer->import($person);
        $this->assertSame(now()->toDateTimeString(), $person->refresh()->updated_at?->toDateTimeString());
    }

    public function test_sync_marks_are_not_a_change(): void
    {
        $anime = Anime::factory()->create(['updated_at' => self::CHANGED_AT]);

        $anime->markSyncFailed();
        $this->assertSame(1, $anime->refresh()->failed_sync_count);
        $anime->markAsSynced();

        $this->assertSame(0, $anime->refresh()->failed_sync_count);
        $this->assertNotNull($anime->last_synced_at);
        $this->assertSame(self::CHANGED_AT, $anime->updated_at?->toDateTimeString());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }
}
