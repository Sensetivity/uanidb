<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Enums\ContinuationEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Franchise\FranchiseFinder;
use App\Domain\AnimeDescriptions\Franchise\NameGlossary;
use App\Domain\AnimeDescriptions\Franchise\PreviousTexts;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FranchiseTest extends TestCase
{
    use RefreshDatabase;

    public function test_continuation_is_known_only_for_synced_cards(): void
    {
        $finder = app(FranchiseFinder::class);
        $first = Anime::factory()->recentlySynced()->create(['title' => 'First', 'aired_from' => '2010-01-01']);
        $second = Anime::factory()->recentlySynced()->create(['title' => 'Second', 'aired_from' => '2012-01-01']);
        $third = Anime::factory()->neverSynced()->create();
        $this->relate($second, $first, AnimeRelationEnum::PREQUEL);
        $this->relate($second, $third, AnimeRelationEnum::SEQUEL);

        $this->assertSame(ContinuationEnum::First, $finder->continuation($first));
        $this->assertSame(ContinuationEnum::Sequel, $finder->continuation($second));
        $this->assertSame(ContinuationEnum::Sequel, $finder->continuation($third));
        $this->assertSame(ContinuationEnum::Unknown, $finder->continuation(Anime::factory()->neverSynced()->create()));
        $this->assertSame(['First', 'Second'], $finder->previousTitles($third));
    }

    public function test_franchise_follows_links_in_both_directions(): void
    {
        [$a, $b, $c, $crossover, $cameo] = Anime::factory()->count(5)->create()->all();
        $this->relate($a, $b, AnimeRelationEnum::SEQUEL);
        $this->relate($b, $a, AnimeRelationEnum::PREQUEL);
        $this->relate($c, $b, AnimeRelationEnum::PARENT_STORY);
        $this->relate($a, $crossover, AnimeRelationEnum::OTHER);
        $this->relate($a, $cameo, AnimeRelationEnum::CHARACTER_STORY);

        $this->assertEqualsCanonicalizing([$b->id, $c->id], app(FranchiseFinder::class)->ids($a));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], app(FranchiseFinder::class)->ids($c));
    }

    public function test_glossary_ignores_unapproved_names_from_other_batches(): void
    {
        [$anime, $related] = Anime::factory()->count(2)->create()->all();
        $this->relate($anime, $related, AnimeRelationEnum::PREQUEL);
        $this->describe($related, DescriptionStatusEnum::InReview, [$this->hero('Мао')]);

        $this->assertSame([], app(NameGlossary::class)->for(AnimeDescription::factory()->for($anime)->create()));
    }

    public function test_glossary_prefers_approved_names_and_ignores_rejected_ones(): void
    {
        [$anime, $approved, $sameBatch, $rejected] = Anime::factory()->count(4)->create()->all();
        foreach ([$approved, $sameBatch, $rejected] as $related) {
            $this->relate($anime, $related, AnimeRelationEnum::SEQUEL);
        }
        $batch = AnimeDescriptionBatch::factory()->create();
        $this->describe($sameBatch, DescriptionStatusEnum::InReview, [$this->hero('Джінсі', ['Jinshi']), $this->hero('Лакан')], $batch);
        $this->describe($approved, DescriptionStatusEnum::Published, [$this->hero('Джінші', ['Jinshi'])]);
        $this->describe($rejected, DescriptionStatusEnum::Rejected, [$this->hero('Мао')]);
        $description = AnimeDescription::factory()->for($batch, 'batch')->for($anime)->create();

        $this->assertSame(['Джінші', 'Лакан'], array_column(app(NameGlossary::class)->for($description), 'use'));
    }

    public function test_last_three_earlier_texts_are_passed_with_the_newest_wording(): void
    {
        $batch = AnimeDescriptionBatch::factory()->create();
        $parts = [];
        foreach (range(0, 6) as $number) {
            $parts[] = Anime::factory()->create(['title' => "Part {$number}", 'aired_from' => (2010 + $number) . '-01-01', 'synopsis_uk' => $number === 5 ? null : "Сайт {$number}"]);
            if ($number > 0) {
                $this->relate($parts[$number], $parts[$number - 1], AnimeRelationEnum::PREQUEL);
            }
        }
        AnimeDescription::factory()->for($batch, 'batch')->for($parts[4])->create(['status' => DescriptionStatusEnum::InReview, 'text' => 'Нова 4']);
        AnimeDescription::factory()->for($parts[3])->create(['status' => DescriptionStatusEnum::InReview, 'text' => 'Чужа партія']);
        AnimeDescription::factory()->for($parts[2])->create(['status' => DescriptionStatusEnum::Approved, 'text' => 'Схвалена 2']);
        AnimeDescription::factory()->for($parts[1])->create(['status' => DescriptionStatusEnum::Published, 'text' => 'Текст до правки на сайті']);
        $texts = app(PreviousTexts::class);

        $this->assertSame([
            ['title' => 'Part 2', 'text' => 'Схвалена 2'],
            ['title' => 'Part 3', 'text' => 'Сайт 3'],
            ['title' => 'Part 4', 'text' => 'Нова 4'],
        ], $texts->for(AnimeDescription::factory()->for($batch, 'batch')->for($parts[6])->create()));
        $this->assertSame(['Сайт 0', 'Сайт 1'], array_column($texts->for(AnimeDescription::factory()->for($parts[2])->create()), 'text'));
    }

    public function test_older_parts_go_first_and_unknown_dates_last(): void
    {
        $batch = AnimeDescriptionBatch::factory()->create();
        foreach (['2020-01-01', null, '2010-01-01'] as $date) {
            AnimeDescription::factory()->for($batch, 'batch')->for(Anime::factory()->create(['aired_from' => $date]))->create();
        }

        $ordered = app(FranchiseFinder::class)->order($batch->descriptions()->with('anime')->get());

        $this->assertSame(['2010-01-01', '2020-01-01', null], $ordered->map(fn (AnimeDescription $item): ?string => $item->anime->aired_from?->toDateString())->values()->all());
    }

    /**
     * @param list<array{use: string, who: string, variants: list<string>}> $names
     */
    private function describe(Anime $anime, DescriptionStatusEnum $status, array $names, ?AnimeDescriptionBatch $batch = null): void
    {
        AnimeDescription::factory()
            ->for($batch ?? AnimeDescriptionBatch::factory()->create(), 'batch')
            ->for($anime)
            ->create(['status' => $status, 'names' => $names]);
    }

    /**
     * @param list<string> $variants
     *
     * @return array{use: string, who: string, variants: list<string>}
     */
    private function hero(string $use, array $variants = []): array
    {
        return ['use' => $use, 'who' => 'герой, він', 'variants' => $variants];
    }

    private function relate(Anime $anime, Anime $related, AnimeRelationEnum $type): void
    {
        $anime->relatedAnime()->attach($related, ['relation_type' => $type]);
    }
}
