<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeEntryDto;
use App\Domain\AnimeImport\Dto\RelatedAnimeGroupDto;
use App\Domain\AnimeImport\Enums\MalEntryTypeEnum;
use App\Domain\AnimeImport\Processors\RelatedAnimeProcessor;
use App\Domain\Catalog\AnimeRelations;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelatedAnimeProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_preserves_manual_changes_and_removals_while_syncing_other_links(): void
    {
        [$anime, $edited, $removed, $manual, $stale] = Anime::factory()->count(5)->create();
        $anime->relatedAnime()->attach([$edited->id, $removed->id, $stale->id], ['relation_type' => AnimeRelationEnum::OTHER]);
        $links = new AnimeRelations();
        $links->save($anime, $edited->id, AnimeRelationEnum::PREQUEL, true, $edited);
        $links->save($anime, $manual->id, AnimeRelationEnum::OTHER, false);
        $links->remove($anime, $removed, false);

        (new RelatedAnimeProcessor())->sync($anime, $this->makeDto([
            new RelatedAnimeGroupDto(AnimeRelationEnum::SEQUEL, [
                new RelatedAnimeEntryDto($edited->mal_id, MalEntryTypeEnum::Anime, $edited->title),
                new RelatedAnimeEntryDto($removed->mal_id, MalEntryTypeEnum::Anime, $removed->title),
                new RelatedAnimeEntryDto($anime->mal_id, MalEntryTypeEnum::Anime, $anime->title),
                new RelatedAnimeEntryDto(181005, MalEntryTypeEnum::Anime, 'New sequel'),
            ]),
        ]));

        $this->assertCount(3, $anime->relatedAnime);
        $this->assertTrue($anime->prequels()->sole()->is($edited));
        $this->assertTrue($anime->relatedAnime->contains($manual));
        $this->assertSame('New sequel', $anime->sequels()->sole()->title);
        $this->assertTrue($edited->sequels()->sole()->is($anime));
    }

    public function test_only_valid_anime_entries_replace_links(): void
    {
        $anime = Anime::factory()->create();
        $related = Anime::factory()->create();
        $anime->relatedAnime()->attach($related->id, ['relation_type' => AnimeRelationEnum::SEQUEL->value]);

        $processor = new RelatedAnimeProcessor();
        $processor->sync($anime, $this->makeDto([
            new RelatedAnimeGroupDto(AnimeRelationEnum::SEQUEL, [new RelatedAnimeEntryDto(10, MalEntryTypeEnum::Manga, 'Manga')]),
            new RelatedAnimeGroupDto(AnimeRelationEnum::SEQUEL, [new RelatedAnimeEntryDto(0, MalEntryTypeEnum::Anime, '')]),
        ]));
        $this->assertTrue($anime->relatedAnime()->sole()->is($related));

        $processor->sync($anime, $this->makeDto([
            new RelatedAnimeGroupDto(AnimeRelationEnum::SEQUEL, [new RelatedAnimeEntryDto(11, MalEntryTypeEnum::Anime, 'New sequel')]),
        ]));
        $this->assertSame('New sequel', $anime->relatedAnime()->sole()->title);
    }

    public function test_sync_accepts_a_deleted_related_anime(): void
    {
        $anime = Anime::factory()->create();
        $deleted = Anime::factory()->create(['mal_id' => 9002]);
        $deleted->delete();

        (new RelatedAnimeProcessor())->sync($anime, $this->makeDto([
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::SEQUEL,
                entries: [new RelatedAnimeEntryDto(malId: 9002, type: MalEntryTypeEnum::Anime, name: 'Deleted')],
            ),
        ]));

        $this->assertTrue($deleted->refresh()->trashed());
        $this->assertDatabaseHas('related_anime', ['anime_id' => $anime->id, 'related_anime_id' => $deleted->id]);
    }

    public function test_sync_creates_stub_anime_and_attaches_relation(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::SEQUEL,
                entries: [
                    new RelatedAnimeEntryDto(malId: 9001, type: MalEntryTypeEnum::Anime, name: 'Sequel Anime'),
                ],
            ),
        ]);

        (new RelatedAnimeProcessor())->sync($anime, $dto);

        $this->assertDatabaseHas('animes', [
            'mal_id' => 9001,
            'title' => 'Sequel Anime',
            'type' => AnimeTypeEnum::UNKNOWN->value,
            'status' => AnimeStatusEnum::NOT_YET_AIRED->value,
        ]);

        $related = $anime->relatedAnime()->get();
        $this->assertCount(1, $related);
        $this->assertEquals(AnimeRelationEnum::SEQUEL->value, $related->first()->pivot->relation_type);
    }

    public function test_sync_does_nothing_with_empty_relations(): void
    {
        $anime = Anime::factory()->create();

        (new RelatedAnimeProcessor())->sync($anime, $this->makeDto([]));

        $this->assertCount(0, $anime->relatedAnime()->get());
    }

    public function test_sync_handles_multiple_relation_groups(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::SEQUEL,
                entries: [
                    new RelatedAnimeEntryDto(malId: 8001, type: MalEntryTypeEnum::Anime, name: 'Sequel'),
                ],
            ),
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::SPIN_OFF,
                entries: [
                    new RelatedAnimeEntryDto(malId: 8002, type: MalEntryTypeEnum::Anime, name: 'Spin Off'),
                ],
            ),
        ]);

        (new RelatedAnimeProcessor())->sync($anime, $dto);

        $this->assertCount(2, $anime->relatedAnime()->get());
    }

    public function test_sync_reuses_existing_anime_by_mal_id(): void
    {
        $anime = Anime::factory()->create();
        $existing = Anime::factory()->create(['mal_id' => 7777, 'title' => 'Already Exists']);

        $dto = $this->makeDto([
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::PREQUEL,
                entries: [
                    new RelatedAnimeEntryDto(malId: 7777, type: MalEntryTypeEnum::Anime, name: 'Already Exists'),
                ],
            ),
        ]);

        (new RelatedAnimeProcessor())->sync($anime, $dto);

        $this->assertEquals(1, Anime::query()->where('mal_id', 7777)->count());
        $this->assertCount(1, $anime->relatedAnime()->get());
    }

    public function test_sync_skips_non_anime_entries(): void
    {
        $anime = Anime::factory()->create();

        $dto = $this->makeDto([
            new RelatedAnimeGroupDto(
                relation: AnimeRelationEnum::ADAPTATION,
                entries: [
                    new RelatedAnimeEntryDto(malId: 100, type: MalEntryTypeEnum::Manga, name: 'Some Manga'),
                ],
            ),
        ]);

        (new RelatedAnimeProcessor())->sync($anime, $dto);

        $this->assertCount(0, $anime->relatedAnime()->get());
    }

    private function makeDto(array $relatedAnime): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: new AnimeDto(
                malId: 1,
                title: 'Test',
                type: AnimeTypeEnum::TV,
                relatedAnime: $relatedAnime,
            ),
        );
    }
}
