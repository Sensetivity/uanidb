<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\PersonDto;
use App\Domain\AnimeImport\Processors\StaffProcessor;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_role_survives_an_import_and_stays_manual(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create(['mal_id' => 1]);
        $anime->people()->attach($person, ['role' => 'Director', 'is_manual' => true]);
        $anime->people()->attach($person, ['role' => 'Script', 'is_manual' => true]);
        $anime->people()->attach($person, ['role' => 'Music']);

        (new StaffProcessor())->sync($anime, $this->makeDto([new PersonDto(malId: 1, name: 'Person', positions: ['Director', 'Storyboard'])]));

        $this->assertEquals(['Director' => 1, 'Script' => 1, 'Storyboard' => 0], DB::table('anime_person')->pluck('is_manual', 'role')->all());
    }

    public function test_refresh_replaces_roles_only_with_data(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create();
        $anime->people()->attach($person->id, ['role' => 'Director']);

        $processor = new StaffProcessor();
        $processor->sync($anime, $this->makeDto([new PersonDto(malId: 123, name: 'Missing roles', positions: [])]));
        $this->assertTrue($anime->people()->sole()->is($person));

        $data = $this->makeDto([new PersonDto(malId: 125, name: 'New staff', positions: ['Writer'])]);
        $processor->sync($anime, $data);
        $processor->sync($anime, $data);

        $this->assertSame('Writer', $anime->people()->sole()->pivot->role);
    }

    public function test_sync_creates_person_and_attaches_with_positions(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new PersonDto(
                malId: 4001,
                name: 'Hayao Miyazaki',
                imageUrl: 'https://example.com/miyazaki.jpg',
                positions: ['Director', 'Script'],
            ),
        ]);

        (new StaffProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('people', ['mal_id' => 4001, 'name' => 'Hayao Miyazaki']);

        $roles = DB::table('anime_person')
            ->where('anime_id', $anime->id)
            ->pluck('role')
            ->toArray();

        $this->assertContains('Director', $roles);
        $this->assertContains('Script', $roles);
    }

    public function test_sync_does_nothing_with_empty_staff(): void
    {
        $anime = Anime::factory()->create();

        (new StaffProcessor())->sync($anime, $this->makeDto([]));

        $this->assertEquals(0, DB::table('anime_person')->where('anime_id', $anime->id)->count());
    }

    public function test_sync_handles_person_with_multiple_positions(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new PersonDto(
                malId: 7001,
                name: 'Multi-role Staff',
                positions: ['Director', 'Script', 'Storyboard'],
            ),
        ]);

        (new StaffProcessor())->sync($anime, $dto);

        $count = DB::table('anime_person')
            ->where('anime_id', $anime->id)
            ->count();

        $this->assertEquals(3, $count);
    }

    public function test_sync_ignores_duplicate_position_entries(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new PersonDto(malId: 6001, name: 'Staff A', positions: ['Director']),
        ]);

        $processor = new StaffProcessor();
        $processor->sync($anime, $dto);
        $processor->sync($anime, $dto);

        $count = DB::table('anime_person')
            ->where('anime_id', $anime->id)
            ->where('role', 'Director')
            ->count();

        $this->assertEquals(1, $count);
    }

    public function test_sync_restores_trashed_person_identity(): void
    {
        $anime = Anime::factory()->create();
        $person = Person::factory()->create(['mal_id' => 8001, 'name' => 'Old Name']);
        $person->delete();

        $dto = $this->makeDto([
            new PersonDto(malId: 8001, name: 'Restored Name', positions: ['Producer']),
        ]);

        (new StaffProcessor())->sync($anime, $dto);

        $restored = Person::query()->where('mal_id', 8001)->sole();
        $this->assertSame($person->id, $restored->id);
        $this->assertSame('Restored Name', $restored->name);
    }

    public function test_sync_updates_existing_person(): void
    {
        $anime = Anime::factory()->create();
        Person::query()->create(['mal_id' => 5001, 'name' => 'Old Name']);

        $dto = $this->makeDto([
            new PersonDto(malId: 5001, name: 'Updated Name', positions: ['Producer']),
        ]);

        (new StaffProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('people', ['mal_id' => 5001, 'name' => 'Updated Name']);
        $this->assertEquals(1, Person::query()->where('mal_id', 5001)->count());
    }

    private function makeDto(array $staff): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: new AnimeDto(malId: 1, title: 'Test', type: AnimeTypeEnum::TV),
            staff: $staff,
        );
    }
}
