<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Actions\CreateBatchAction;
use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CreateBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sequel_does_not_take_the_text_of_an_earlier_part(): void
    {
        [$first, $second] = [$this->anime(1, 'First plot.', ['Спільний опис.']), $this->anime(2, 'Second plot.', ['Спільний опис.'])];
        $second->relatedAnime()->attach($first, ['relation_type' => AnimeRelationEnum::PREQUEL]);

        $descriptions = $this->create([$first->id, $second->id])->descriptions()->get()->keyBy('anime_id');

        $this->assertSame(['Спільний опис.', 'First plot.'], array_column($descriptions[$first->id]->sources, 'text'));
        $this->assertSame(['Second plot.'], array_column($descriptions[$second->id]->sources, 'text'));
    }

    public function test_a_sequel_keeps_the_text_of_an_earlier_part_when_there_is_no_other(): void
    {
        [$first, $second] = [$this->anime(1, null, ['Спільний опис.']), $this->anime(2, null, ['Спільний опис.'])];
        $second->relatedAnime()->attach($first, ['relation_type' => AnimeRelationEnum::PREQUEL]);

        $this->assertSame(['Спільний опис.'], array_column($this->create([$second->id])->descriptions()->sole()->sources, 'text'));
    }

    /**
     * @param array<int, int|string> $ids
     */
    public function test_an_anime_deleted_meanwhile_is_not_left_out_silently(): void
    {
        $deleted = Anime::factory()->create(['synopsis' => 'Plot.']);
        $deleted->delete();

        $this->expectException(DescriptionException::class);

        app(CreateBatchAction::class)->handle(User::factory()->create(), [$deleted->id]);
    }

    public function test_anime_from_an_unfinished_batch_is_refused_by_name(): void
    {
        $busy = Anime::factory()->create(['title' => 'Busy One', 'synopsis' => 'Plot.']);
        $free = Anime::factory()->create(['synopsis' => 'Plot.']);
        $this->create([$busy->id]);

        try {
            $this->create([$free->id, $busy->id]);
            $this->fail('The batch was created.');
        } catch (DescriptionException $exception) {
            $this->assertStringContainsString('Busy One', $exception->getMessage());
        }

        $this->assertSame(1, AnimeDescriptionBatch::query()->count());
        $this->assertSame(1, AnimeDescription::query()->count());
    }

    public function test_anime_without_sources_is_refused_by_name(): void
    {
        $anime = Anime::factory()->create(['title' => 'Empty One', 'synopsis' => null]);

        $this->expectException(DescriptionException::class);
        $this->expectExceptionMessage('Empty One');

        $this->create([$anime->id]);
    }

    public function test_batch_keeps_the_sources_it_was_created_with(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create(['synopsis' => 'Old plot.']);

        $batch = app(CreateBatchAction::class)->handle($user, [$anime->id, $anime->id]);
        $anime->update(['synopsis' => 'New plot.']);

        $description = $batch->descriptions()->sole();
        $this->assertSame($user->id, $batch->user_id);
        $this->assertSame(DescriptionStatusEnum::Queued, $description->status);
        $this->assertSame('Old plot.', $description->sources[0]['text']);
    }

    #[TestWith([0])]
    #[TestWith([11])]
    public function test_batch_size_is_limited(int $size): void
    {
        $ids = Anime::factory()->count($size)->create(['synopsis' => 'Plot.'])->modelKeys();

        $this->expectException(DescriptionException::class);

        $this->create($ids);
    }

    public function test_forbidden_transition_changes_nothing(): void
    {
        $description = AnimeDescription::factory()->create(['status' => DescriptionStatusEnum::Published]);

        try {
            DescriptionState::move($description, DescriptionStatusEnum::Approved, ['text' => 'Інший']);
            $this->fail('The transition was allowed.');
        } catch (DescriptionException) {
            $this->assertSame(DescriptionStatusEnum::Published, $description->refresh()->status);
            $this->assertNotSame('Інший', $description->text);
        }
    }

    public function test_rejected_anime_can_be_taken_again(): void
    {
        $anime = Anime::factory()->create(['synopsis' => 'Plot.']);
        $batch = $this->create([$anime->id]);
        $this->assertFalse($batch->isFinished());

        DescriptionState::move($batch->descriptions()->sole(), DescriptionStatusEnum::Rejected);

        $this->assertTrue($batch->isFinished());
        $this->assertSame(1, $this->create([$anime->id])->descriptions()->count());
    }

    public function test_the_ai_mark_disappears_with_the_text_but_survives_an_edit(): void
    {
        $description = AnimeDescription::factory()->create();
        $anime = $description->anime;
        $anime->update(['synopsis_uk' => 'Опис', 'synopsis_uk_description_id' => $description->id]);

        $anime->update(['synopsis_uk' => 'Виправлений опис']);
        $this->assertTrue($anime->synopsisDescription()->is($description));

        $anime->update(['synopsis_uk' => '']);
        $this->assertNull($anime->refresh()->synopsis_uk_description_id);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * @param list<string> $ukrainian
     */
    private function anime(int $malId, ?string $synopsis, array $ukrainian): Anime
    {
        $texts = array_map(static fn (string $text): array => ['text' => $text, 'sources' => ['toloka-1']], $ukrainian);
        Storage::disk('local')->put("uk-data/anime/mal-{$malId}.json", (string) json_encode(['descriptions_uk' => $texts]));

        return Anime::factory()->create(['mal_id' => $malId, 'synopsis' => $synopsis]);
    }

    private function create(array $ids): AnimeDescriptionBatch
    {
        return app(CreateBatchAction::class)->handle(User::factory()->create(), array_values(array_map(intval(...), $ids)));
    }
}
