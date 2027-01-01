<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\VoiceActorDto;
use App\Domain\AnimeImport\Processors\CharacterProcessor;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CharacterProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_voice_survives_an_import_and_stays_manual(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create(['mal_id' => 1]);
        $person = Person::factory()->create(['mal_id' => 2]);
        $character->voiceActors()->attach($person, ['anime_id' => $anime->id, 'language' => 'Japanese', 'is_manual' => true]);
        $character->voiceActors()->attach($person, ['anime_id' => $anime->id, 'language' => 'Korean', 'is_manual' => true]);
        $character->voiceActors()->attach($person, ['anime_id' => $anime->id, 'language' => 'French']);

        (new CharacterProcessor())->sync($anime, $this->makeDto([
            new CharacterDto(malId: 1, name: 'Character', voiceActors: [
                new VoiceActorDto(malId: 2, name: 'Person'),
                new VoiceActorDto(malId: 2, name: 'Person', language: 'English'),
            ]),
        ]));

        $this->assertEquals(['English' => 0, 'Japanese' => 1, 'Korean' => 1], DB::table('character_voice')->orderBy('language')->pluck('is_manual', 'language')->all());
    }

    public function test_partial_cast_refresh_keeps_voices_only_for_characters_without_new_voices(): void
    {
        $anime = Anime::factory()->create();
        $processor = new CharacterProcessor();
        $first = new VoiceActorDto(100, 'First voice', language: 'Japanese');
        $second = new VoiceActorDto(101, 'New voice', language: 'Japanese');
        $processor->sync($anime, $this->makeDto([
            new CharacterDto(1, 'First', voiceActors: [$first]),
            new CharacterDto(2, 'Second', voiceActors: [$first]),
        ]));
        $processor->sync($anime, $this->makeDto([
            new CharacterDto(1, 'First'),
            new CharacterDto(2, 'Second', voiceActors: [$second]),
        ]));

        $this->assertDatabaseCount('character_voice', 2);
        $this->assertDatabaseHas('character_voice', [
            'character_id' => Character::query()->where('mal_id', 1)->sole()->id,
            'person_id' => Person::query()->where('mal_id', 100)->sole()->id,
        ]);
        $this->assertDatabaseHas('character_voice', [
            'character_id' => Character::query()->where('mal_id', 2)->sole()->id,
            'person_id' => Person::query()->where('mal_id', 101)->sole()->id,
        ]);
    }

    public function test_refresh_replaces_characters_and_voice_records_only_with_data(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        $person = Person::factory()->create();

        $anime->characters()->attach($character->id, ['role' => CharacterRoleEnum::Main->value]);

        DB::table('character_voice')->insert([
            'character_id' => $character->id,
            'person_id' => $person->id,
            'anime_id' => $anime->id,
            'language' => 'Japanese',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $processor = new CharacterProcessor();
        $processor->sync($anime, $this->makeDto([]));
        $this->assertTrue($anime->characters()->sole()->is($character));
        $this->assertDatabaseHas('character_voice', ['anime_id' => $anime->id]);

        $processor->sync($anime, $this->makeDto([
            new CharacterDto(malId: 1003, name: 'Replacement', role: CharacterRoleEnum::Main),
        ]));

        $this->assertSame('Replacement', $anime->characters()->sole()->name);
        $this->assertDatabaseMissing('character_voice', ['anime_id' => $anime->id]);
    }

    public function test_sync_creates_characters_and_attaches_to_anime(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new CharacterDto(
                malId: 1001,
                name: 'Naruto Uzumaki',
                imageUrl: 'https://example.com/naruto.jpg',
                role: CharacterRoleEnum::Main,
            ),
            new CharacterDto(
                malId: 1002,
                name: 'Sasuke Uchiha',
                role: CharacterRoleEnum::Supporting,
            ),
        ]);

        (new CharacterProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('characters', ['mal_id' => 1001, 'name' => 'Naruto Uzumaki']);
        $this->assertDatabaseHas('characters', ['mal_id' => 1002, 'name' => 'Sasuke Uchiha']);
        $this->assertCount(2, $anime->characters()->get());

        $mainChar = $anime->characters()->where('mal_id', 1001)->first();
        $this->assertEquals(CharacterRoleEnum::Main->value, $mainChar->pivot->role);
    }

    public function test_sync_creates_voice_actors_for_characters(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new CharacterDto(
                malId: 2001,
                name: 'Test Character',
                role: CharacterRoleEnum::Main,
                voiceActors: [
                    new VoiceActorDto(malId: 3001, name: 'Junko Takeuchi', language: 'Japanese'),
                    new VoiceActorDto(malId: 3002, name: 'Maile Flanagan', language: 'English'),
                ],
            ),
        ]);

        (new CharacterProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('people', ['mal_id' => 3001, 'name' => 'Junko Takeuchi']);
        $this->assertDatabaseHas('people', ['mal_id' => 3002, 'name' => 'Maile Flanagan']);

        $voiceRecords = DB::table('character_voice')->where('anime_id', $anime->id)->get();
        $this->assertCount(2, $voiceRecords);
    }

    public function test_sync_does_nothing_with_empty_characters(): void
    {
        $anime = Anime::factory()->create();

        (new CharacterProcessor())->sync($anime, $this->makeDto([]));

        $this->assertCount(0, $anime->characters()->get());
    }

    public function test_sync_ignores_duplicate_voice_actor_entries(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new CharacterDto(
                malId: 6001,
                name: 'Char A',
                role: CharacterRoleEnum::Main,
                voiceActors: [
                    new VoiceActorDto(malId: 7001, name: 'VA One', language: 'Japanese'),
                ],
            ),
        ]);

        $processor = new CharacterProcessor();
        $processor->sync($anime, $dto);
        // Sync again — insertOrIgnore should prevent duplicates
        $processor->sync($anime, $dto);

        $voiceRecords = DB::table('character_voice')
            ->where('anime_id', $anime->id)
            ->where('person_id', Person::query()->where('mal_id', 7001)->first()->id)
            ->count();

        $this->assertEquals(1, $voiceRecords);
    }

    public function test_sync_restores_trashed_character_and_voice_actor_identities(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create(['mal_id' => 8001, 'name' => 'Old Character']);
        $person = Person::factory()->create(['mal_id' => 8002, 'name' => 'Old Voice Actor']);
        $character->delete();
        $person->delete();

        $dto = $this->makeDto([
            new CharacterDto(
                malId: 8001,
                name: 'Restored Character',
                role: CharacterRoleEnum::Main,
                voiceActors: [
                    new VoiceActorDto(malId: 8002, name: 'Restored Voice Actor', language: 'Japanese'),
                ],
            ),
        ]);

        (new CharacterProcessor())->sync($anime, $dto);

        $restoredCharacter = Character::query()->where('mal_id', 8001)->sole();
        $restoredPerson = Person::query()->where('mal_id', 8002)->sole();
        $this->assertSame($character->id, $restoredCharacter->id);
        $this->assertSame('Restored Character', $restoredCharacter->name);
        $this->assertSame($person->id, $restoredPerson->id);
        $this->assertSame('Restored Voice Actor', $restoredPerson->name);
    }

    public function test_sync_updates_existing_character(): void
    {
        $anime = Anime::factory()->create();
        Character::query()->create(['mal_id' => 5001, 'name' => 'Old Name']);

        $dto = $this->makeDto([
            new CharacterDto(malId: 5001, name: 'Updated Name', role: CharacterRoleEnum::Main),
        ]);

        (new CharacterProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('characters', ['mal_id' => 5001, 'name' => 'Updated Name']);
        $this->assertEquals(1, Character::query()->where('mal_id', 5001)->count());
    }

    private function makeDto(array $characters): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: new AnimeDto(malId: 1, title: 'Test', type: AnimeTypeEnum::TV),
            characters: $characters,
        );
    }
}
