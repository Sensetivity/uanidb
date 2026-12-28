<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Models\Anime;
use App\Models\Episode;
use App\Services\AnimeImport\Processors\EpisodeProcessor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EpisodeProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_list_keeps_episodes(): void
    {
        $anime = Anime::factory()->create();
        Episode::factory()->count(3)->sequence(
            ['number' => 1],
            ['number' => 2],
            ['number' => 3],
        )->create(['anime_id' => $anime->id]);

        (new EpisodeProcessor())->sync($anime, $this->makeDto([]));

        $this->assertSame(3, $anime->episodes()->count());
    }

    public function test_sync_creates_episodes(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new EpisodeDto(
                malId: 1,
                number: 1,
                title: 'Pilot',
                titleJa: 'パイロット',
                titleRo: 'Pairotto',
                aired: Carbon::parse('2024-01-15'),
                duration: 24,
            ),
            new EpisodeDto(malId: 2, number: 2, title: 'Episode 2'),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $this->assertEquals(2, $anime->episodes()->count());
        $this->assertDatabaseHas('episodes', [
            'anime_id' => $anime->id,
            'number' => 1,
            'title' => 'Pairotto',
            'title_en' => 'Pilot',
            'title_ja' => 'パイロット',
        ]);
    }

    public function test_sync_defaults_to_regular_type(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'Normal Episode'),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $episode = $anime->episodes()->first();
        $this->assertEquals(EpisodeTypeEnum::Regular, $episode->type);
    }

    public function test_sync_does_nothing_with_empty_episodes(): void
    {
        $anime = Anime::factory()->create();

        (new EpisodeProcessor())->sync($anime, $this->makeDto([]));

        $this->assertEquals(0, $anime->episodes()->count());
    }

    public function test_sync_preserves_long_titles_and_generates_distinct_slugs_that_fit(): void
    {
        $title = str_repeat('A very long episode title ', 12) . 'Finale';
        $dto = $this->makeDto([new EpisodeDto(malId: 23, number: 23, title: $title)]);
        $slugs = [];

        foreach (Anime::factory()->count(2)->create(['type' => AnimeTypeEnum::TV]) as $anime) {
            (new EpisodeProcessor())->sync($anime, $dto);
            $episode = $anime->episodes()->sole();

            $this->assertSame($title, $episode->title);
            $this->assertLessThanOrEqual(255, strlen($episode->slug));
            $slugs[] = $episode->slug;
        }

        $this->assertNotSame($slugs[0], $slugs[1]);
    }

    public function test_sync_sets_filler_type(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'Filler Episode', filler: true),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $episode = $anime->episodes()->first();
        $this->assertEquals(EpisodeTypeEnum::Filler, $episode->type);
    }

    public function test_sync_sets_recap_type(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'Recap', recap: true),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $episode = $anime->episodes()->first();
        $this->assertEquals(EpisodeTypeEnum::Recap, $episode->type);
    }

    public function test_sync_updates_existing_episode_by_number(): void
    {
        $anime = Anime::factory()->create();
        Episode::factory()->create([
            'anime_id' => $anime->id,
            'number' => 1,
            'title' => 'Old Title',
        ]);

        $dto = $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'Updated Title'),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $this->assertEquals(1, $anime->episodes()->count());
        $this->assertDatabaseHas('episodes', ['anime_id' => $anime->id, 'title_en' => 'Updated Title']);
    }

    public function test_sync_updates_in_place_preserving_manual_data_and_removing_stale_episodes(): void
    {
        $anime = Anime::factory()->create();
        $kept = Episode::factory()->for($anime)->create(['number' => 1, 'title_uk' => 'Перший', 'duration' => 24, 'rating' => 4.2]);
        $trashed = Episode::factory()->for($anime)->create(['number' => 2]);
        $trashed->delete();
        $stale = Episode::factory()->for($anime)->create(['number' => 3]);

        (new EpisodeProcessor())->sync($anime, $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'Updated'),
            new EpisodeDto(malId: 2, number: 2, title: 'Second', rating: 4.5),
        ]));

        $kept->refresh();
        $this->assertSame('Updated', $kept->title);
        $this->assertSame('Перший', $kept->title_uk);
        $this->assertSame(24, $kept->duration);
        $this->assertSame(4.2, $kept->rating);
        $this->assertSame(4.5, $trashed->refresh()->rating);
        $this->assertNotSoftDeleted($trashed);
        $this->assertModelMissing($stale);
    }

    public function test_sync_uses_title_ro_over_title_when_available(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new EpisodeDto(malId: 1, number: 1, title: 'English Title', titleRo: 'Romaji Title'),
        ]);

        (new EpisodeProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('episodes', [
            'anime_id' => $anime->id,
            'title' => 'Romaji Title',
            'title_en' => 'English Title',
        ]);
    }

    private function makeDto(array $episodes): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: new AnimeDto(malId: 1, title: 'Test', type: AnimeTypeEnum::TV),
            episodes: $episodes,
        );
    }
}
