<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Actions\PublishDescriptionsAction;
use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\Localization\TranslationService;
use App\Models\Anime;
use App\Models\AnimeDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishDescriptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_anime_and_an_unapproved_text_do_not_stop_the_others(): void
    {
        $deleted = $this->approved();
        $deleted->anime->delete();
        $inReview = AnimeDescription::factory()->written()->create();
        $good = $this->approved();

        $result = $this->publish([$deleted, $inReview, $good]);

        $this->assertSame([$good->id], $result['published']);
        $this->assertSame([$deleted->id, $inReview->id], array_keys($result['skipped']));
        $this->assertStringContainsString($deleted->anime->title, $result['skipped'][$deleted->id]);
        $this->assertNull($inReview->anime->refresh()->synopsis_uk);
    }

    public function test_an_approved_text_is_written_to_the_anime(): void
    {
        $this->freezeSecond();
        $description = $this->approved();

        $this->assertSame(['published' => [$description->id], 'skipped' => []], $this->publish([$description]));

        $description->refresh();
        $this->assertSame($description->text, $description->anime->synopsis_uk);
        $this->assertSame($description->id, $description->anime->synopsis_uk_description_id);
        $this->assertSame(DescriptionStatusEnum::Published, $description->status);
        $this->assertTrue(now()->equalTo($description->published_at));
        $this->assertNull($description->replaced_text);
    }

    public function test_an_existing_description_is_replaced_only_with_the_hash_the_person_saw(): void
    {
        $description = $this->approved('Старий опис');
        $hash = app(TextChecker::class)->hash('Старий опис');

        $this->assertSkipped($description, []);

        $description->anime->update(['synopsis_uk' => 'Інший опис']);
        $this->assertSkipped($description, [$description->id => $hash]);
        $this->assertSame('Інший опис', $description->anime->refresh()->synopsis_uk);

        $this->publish([$description], [$description->id => app(TextChecker::class)->hash('Інший опис')]);
        $this->assertSame($description->text, $description->anime->refresh()->synopsis_uk);
        $this->assertSame('Інший опис', $description->refresh()->replaced_text);
    }

    public function test_machine_translation_does_not_touch_a_published_text(): void
    {
        Http::preventStrayRequests();
        $description = $this->approved();
        $description->anime->update(['synopsis' => 'A detective.']);
        $this->publish([$description]);

        $this->assertFalse(app(TranslationService::class)->translateAnimeSynopsis($description->anime->refresh()));
        $this->assertSame($description->text, $description->anime->refresh()->synopsis_uk);
    }

    private function approved(?string $synopsis = null): AnimeDescription
    {
        return AnimeDescription::factory()
            ->written(DescriptionStatusEnum::Approved)
            ->for(Anime::factory()->create(['synopsis_uk' => $synopsis]))
            ->create();
    }

    /**
     * @param array<int, string> $hashes
     */
    private function assertSkipped(AnimeDescription $description, array $hashes): void
    {
        $result = $this->publish([$description], $hashes);

        $this->assertSame([], $result['published']);
        $this->assertStringContainsString($description->anime->title, $result['skipped'][$description->id]);
        $this->assertSame(DescriptionStatusEnum::Approved, $description->refresh()->status);
    }

    /**
     * @param list<AnimeDescription> $descriptions
     * @param array<int, string> $hashes
     *
     * @return array{published: list<int>, skipped: array<int, string>}
     */
    private function publish(array $descriptions, array $hashes = []): array
    {
        return app(PublishDescriptionsAction::class)->handle(array_column($descriptions, 'id'), $hashes);
    }
}
