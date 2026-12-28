<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Actions\ReviewDescriptionAction;
use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemTypeEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReviewDescriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_clean_text_is_approved_and_the_approval_can_be_undone(): void
    {
        $user = User::factory()->create();
        $description = AnimeDescription::factory()->written()->create();

        $this->review()->approve($description, $user, $description->refresh()->version());
        $this->assertSame(DescriptionStatusEnum::Approved, $description->refresh()->status);
        $this->assertSame($user->id, $description->reviewed_by);

        $this->review()->undoApproval($description);
        $this->assertSame(DescriptionStatusEnum::InReview, $description->refresh()->status);
        $this->assertNull($description->reviewed_by);
    }

    public function test_a_queued_anime_can_be_removed_but_a_published_one_cannot(): void
    {
        $queued = AnimeDescription::factory()->create();
        $published = AnimeDescription::factory()->written(DescriptionStatusEnum::Published)->create();

        $this->review()->reject($queued, User::factory()->create());

        $this->assertSame(DescriptionStatusEnum::Rejected, $queued->refresh()->status);
        $this->assertRefused(fn () => $this->review()->reject($published, User::factory()->create()));
    }

    public function test_a_return_needs_a_remark_and_counts_rounds(): void
    {
        $description = AnimeDescription::factory()->written()->create();

        $this->assertRefused(fn () => $this->review()->return($description, User::factory()->create(), '  '));
        $this->review()->return($description, User::factory()->create(), ' Замало про кота ');

        $description->refresh();
        $this->assertSame(DescriptionStatusEnum::Returned, $description->status);
        $this->assertSame('Замало про кота', $description->remark);
        $this->assertSame(1, $description->rounds);
    }

    public function test_a_serious_problem_needs_confirmation(): void
    {
        $description = $this->withProblem(ProblemTypeEnum::Spoiler, true);

        $this->assertRefused(fn () => $this->review()->approve($description, User::factory()->create(), $description->refresh()->version()));
        $this->assertSame(DescriptionStatusEnum::InReview, $description->refresh()->status);

        $this->review()->approve($description, User::factory()->create(), $description->version(), confirmed: true);
        $this->assertSame(DescriptionStatusEnum::Approved, $description->refresh()->status);
    }

    public function test_an_edit_repeats_automatic_checks_and_keeps_the_agent_ones(): void
    {
        $description = $this->withProblem(ProblemTypeEnum::Language, false);
        $description->update(['sources' => [['text' => 'старий детектив шукає рудого кота', 'language' => 'uk', 'kind' => 'ukrainian', 'label' => 'Гуртом']]]);
        $generated = $description->generated_text;
        $names = [['use' => 'Мурко', 'who' => 'кіт, він', 'variants' => []]];

        $this->review()->edit($description, "  Старий детектив шукає рудого кота.\n", $names, $description->refresh()->version());

        $description->refresh();
        $problems = array_map(DescriptionProblem::fromArray(...), $description->problems ?? []);
        $this->assertSame('Старий детектив шукає рудого кота.', $description->text);
        $this->assertSame($generated, $description->generated_text);
        $this->assertSame($names, $description->names);
        $this->assertSame([ProblemTypeEnum::Language, ProblemTypeEnum::Length, ProblemTypeEnum::Copied], array_column($problems, 'type'));
        $hash = app(TextChecker::class)->hash($description->text);
        $this->assertNotSame($hash, $problems[0]->textHash);
        $this->assertSame([$hash, $hash], [$problems[1]->textHash, $problems[2]->textHash]);

        $this->review()->edit($description, (string) $generated, $names, $description->version());
        $this->assertSame(['agent'], array_column($description->refresh()->problems ?? [], 'origin'));
    }

    #[TestWith([DescriptionStatusEnum::Approved, 'Новий текст'])]
    #[TestWith([DescriptionStatusEnum::InReview, '  '])]
    public function test_only_a_non_empty_text_in_review_is_edited(DescriptionStatusEnum $status, string $text): void
    {
        $description = AnimeDescription::factory()->written($status)->create();

        $this->assertRefused(fn () => $this->review()->edit($description, $text, [], $description->refresh()->version()));
        $this->assertSame($description->generated_text, $description->refresh()->text);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (DescriptionException $exception) {
            $this->assertNotSame('', $exception->getMessage());

            return;
        }

        $this->fail('The action was allowed.');
    }

    private function review(): ReviewDescriptionAction
    {
        return app(ReviewDescriptionAction::class);
    }

    private function withProblem(ProblemTypeEnum $type, bool $serious): AnimeDescription
    {
        $description = AnimeDescription::factory()->written()->create();
        $hash = app(TextChecker::class)->hash((string) $description->text);
        $problem = new DescriptionProblem($type, $serious, 'кота', 'Коментар', 'Порада', ProblemOriginEnum::Agent, $hash);
        $description->update(['problems' => [$problem->toArray()]]);

        return $description;
    }
}
