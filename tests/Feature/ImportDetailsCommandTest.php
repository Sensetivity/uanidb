<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Jobs\DownloadStudioLogoJob;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ImportLog;
use App\Models\Person;
use App\Models\Studio;
use App\Services\AnimeApi\JikanAnimeApiClientException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Jikan\Exception\BadResponseException;
use Jikan\Exception\ParserException;
use Mockery\MockInterface;
use Tests\TestCase;

class ImportDetailsCommandTest extends TestCase
{
    use RefreshDatabase;

    private MockInterface $provider;

    public function test_batch_fills_missing_episode_details_after_characters_and_skips_recent_episodes(): void
    {
        $anime = Anime::factory()->create();
        $edited = Episode::factory()->for($anime)->create(['number' => 1, 'mal_id' => 1, 'synopsis' => 'Мій опис', 'duration' => null]);
        $empty = Episode::factory()->for($anime)->create(['number' => 2, 'mal_id' => 2, 'aired' => now()->subDays(8)]);
        $missing = Episode::factory()->for($anime)->create(['number' => 3, 'mal_id' => 3]);
        Episode::factory()->for($anime)->create(['number' => 4, 'mal_id' => 4, 'synopsis' => 'Є', 'duration' => 24]);
        Episode::factory()->for($anime)->create(['number' => 5, 'mal_id' => 5, 'aired' => now()->subDays(2)]);
        Episode::factory()->for($anime)->create(['number' => 6, 'mal_id' => null]);
        Episode::factory()->for($anime)->create(['number' => 7, 'mal_id' => 6])->delete();
        $deletedAnime = Anime::factory()->create();
        Episode::factory()->for($deletedAnime)->create();
        $deletedAnime->delete();
        $character = Character::factory()->create();
        $this->provider->shouldReceive('getCharacterDetails')->once()->ordered()->with($character->mal_id)->andReturn(new ProfileDetailsDto());
        foreach ([1, 2] as $number) {
            $this->provider->shouldReceive('getEpisodeDetails')->once()->ordered()->with($anime->mal_id, $number)
                ->andReturn(new EpisodeDto($number, $number, 'Title from MAL', synopsis: 'MAL', duration: 24));
        }
        $this->provider->shouldReceive('getEpisodeDetails')->once()->ordered()->with($anime->mal_id, 3)->andReturnNull();

        $this->artisan('import:details')->assertSuccessful();
        $this->artisan('import:details')->expectsOutputToContain('Processed 0 profile(s)')->assertSuccessful();

        $this->assertSame(['Мій опис', 24], [$edited->refresh()->synopsis, $edited->duration]);
        $this->assertSame(['MAL', 24, $empty->title], [$empty->refresh()->synopsis, $empty->duration, $empty->title]);
        $this->assertNotNull($missing->refresh()->details_synced_at);
        $this->assertNull($missing->synopsis);
    }

    public function test_batch_imports_main_characters_then_key_people_then_other_characters(): void
    {
        $anime = Anime::factory()->create();
        $supporting = Character::factory()->create();
        $main = Character::factory()->create();
        $anime->characters()->attach($supporting, ['role' => CharacterRoleEnum::Supporting->value]);
        $anime->characters()->attach($main, ['role' => CharacterRoleEnum::Main->value]);
        $director = Person::factory()->create();
        $anime->people()->attach($director, ['role' => 'Director']);
        $seiyuu = $this->voiceActor($anime, $main, 'Japanese');
        $this->voiceActor($anime, $main, 'English');
        $animator = Person::factory()->create();
        $anime->people()->attach($animator, ['role' => 'Key Animation']);
        Character::factory()->create()->delete();
        Character::factory()->create(['mal_id' => null]);
        Character::factory()->create(['details_synced_at' => now()]);

        $requested = [];
        $this->provider->shouldReceive('getCharacterDetails')->andReturnUsing(function (int $id) use (&$requested): ProfileDetailsDto {
            $requested[] = "character {$id}";

            return new ProfileDetailsDto();
        });
        $this->provider->shouldReceive('getPersonDetails')->andReturnUsing(function (int $id) use (&$requested): ProfileDetailsDto {
            $requested[] = "person {$id}";

            return new ProfileDetailsDto();
        });

        $this->artisan('import:details', ['--limit' => 3])->assertSuccessful();
        $this->assertSame(["character {$main->mal_id}", "person {$director->mal_id}", "person {$seiyuu->mal_id}"], $requested);

        $this->artisan('import:details')->assertSuccessful();
        $this->artisan('import:details')->assertSuccessful();
        $this->assertCount(4, $requested);
        $this->assertSame("character {$supporting->mal_id}", $requested[3]);
        $this->assertSame(0, ImportLog::query()->count());
    }

    public function test_import_fills_only_empty_fields_and_keeps_edits_made_during_the_request(): void
    {
        $character = Character::factory()->create(['about' => 'Моя біографія']);
        $person = $this->director();
        $this->provider->shouldReceive('getCharacterDetails')->once()->andReturn(new ProfileDetailsDto('MAL', 'スパイク'));
        $this->provider->shouldReceive('getPersonDetails')->once()->andReturnUsing(function () use ($person): ProfileDetailsDto {
            Person::query()->whereKey($person->id)->update(['about' => 'Щойно додано']);

            return new ProfileDetailsDto('MAL', '石塚運昇', CarbonImmutable::parse('1951-05-16'));
        });

        $this->artisan('import:details')->assertSuccessful();

        $character->refresh();
        $this->assertSame('Моя біографія', $character->about);
        $this->assertSame('スパイク', $character->japanese_name);
        $this->assertNotNull($character->details_synced_at);
        $person->refresh();
        $this->assertSame('Щойно додано', $person->about);
        $this->assertSame('石塚運昇', $person->japanese_name);
        $this->assertSame('1951-05-16', $person->birth_date->toDateString());
    }

    public function test_invalid_limit_is_rejected(): void
    {
        $this->artisan('import:details', ['--limit' => '0'])->assertExitCode(2);
    }

    public function test_missing_and_unreadable_profiles_do_not_block_the_next_batches(): void
    {
        $missing = Character::factory()->create();
        $unreadable = Character::factory()->create();
        $this->provider->shouldReceive('getCharacterDetails')->with($missing->mal_id)->once()->andReturnNull();
        $this->provider->shouldReceive('getCharacterDetails')->with($unreadable->mal_id)->once()
            ->andThrow(new JikanAnimeApiClientException('Bad page', 0, new ParserException('Bad page')));

        $this->artisan('import:details')->assertSuccessful();

        $this->assertNotNull($missing->refresh()->details_synced_at);
        $this->assertNotNull($unreadable->refresh()->details_synced_at);
        $this->assertNull($unreadable->about);
    }

    public function test_stops_after_three_network_failures_in_a_row_without_marking_records(): void
    {
        Character::factory()->count(5)->create();
        $this->provider->shouldReceive('getCharacterDetails')->times(3)
            ->andThrow(new JikanAnimeApiClientException('Blocked', 403, new BadResponseException('Blocked', 403)));

        $this->artisan('import:details')->assertFailed();

        $this->assertSame(5, Character::query()->whereNull('details_synced_at')->count());
    }

    public function test_stops_when_every_page_is_unreadable_without_marking_records(): void
    {
        Character::factory()->count(12)->create();
        $this->provider->shouldReceive('getCharacterDetails')->times(10)
            ->andThrow(new JikanAnimeApiClientException('Captcha', 0, new ParserException('Captcha')));

        $this->artisan('import:details')->assertFailed();

        $this->assertSame(12, Character::query()->whereNull('details_synced_at')->count());
    }

    public function test_studios_can_be_imported_alone_and_come_first_in_a_full_batch(): void
    {
        Bus::fake(DownloadStudioLogoJob::class);
        $character = Character::factory()->create();
        $studio = Studio::factory()->create();
        Studio::factory()->create(['details_synced_at' => now()]);
        Studio::factory()->create(['mal_id' => null]);
        $this->provider->shouldReceive('getStudioDetails')->once()->with($studio->mal_id)->andReturn(new ProfileDetailsDto('Про студію'));

        $this->artisan('import:details', ['--studios' => true])->expectsOutputToContain('Processed 1 profile(s)')->assertSuccessful();

        $this->assertSame('Про студію', $studio->refresh()->about);
        $this->assertNull($character->refresh()->details_synced_at);
        Bus::assertDispatchedTimes(DownloadStudioLogoJob::class, 1);

        $second = Studio::factory()->create();
        $this->provider->shouldReceive('getStudioDetails')->once()->with($second->mal_id)->andReturn(new ProfileDetailsDto());

        $this->artisan('import:details', ['--limit' => 1])->assertSuccessful();

        $this->assertNotNull($second->refresh()->details_synced_at);
        $this->assertNull($character->refresh()->details_synced_at);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = $this->mock(AnimeDataProvider::class);
    }

    private function director(): Person
    {
        $person = Person::factory()->create();
        Anime::factory()->create()->people()->attach($person, ['role' => 'Director']);

        return $person;
    }

    private function voiceActor(Anime $anime, Character $character, string $language): Person
    {
        $person = Person::factory()->create();
        DB::table('character_voice')->insert([
            'anime_id' => $anime->id,
            'character_id' => $character->id,
            'person_id' => $person->id,
            'language' => $language,
        ]);

        return $person;
    }
}
