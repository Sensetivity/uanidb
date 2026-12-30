<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Enums\DescriptionStageEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Jobs\RebuildSourceCountsJob;
use App\Domain\AnimeDescriptions\Sources\SourceCounter;
use App\Filament\Resources\AnimeDescriptionBatches\AnimeDescriptionBatchResource;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\CreateDescriptionBatch;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\ListDescriptionBatches;
use App\Filament\Resources\AnimeDescriptionBatches\Pages\ProcessDescriptionBatch;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AnimeDescriptionBatchResourceTest extends TestCase
{
    use RefreshDatabase;

    private AnimeDescriptionBatch $batch;

    // Steps 2 and 3

    #[TestWith([[DescriptionStatusEnum::Queued], 'task'])]
    #[TestWith([[DescriptionStatusEnum::Returned, DescriptionStatusEnum::Approved], 'task'])]
    #[TestWith([[DescriptionStatusEnum::Queued, DescriptionStatusEnum::InReview], 'review'])]
    #[TestWith([[DescriptionStatusEnum::Approved, DescriptionStatusEnum::Rejected], 'publish'])]
    public function test_a_batch_opens_at_the_step_that_needs_attention(array $statuses, string $step): void
    {
        foreach ($statuses as $status) {
            $this->description($status);
        }

        $this->process(null)->assertSet('step', $step);
    }

    public function test_a_clean_text_is_approved_without_a_warning(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview);

        $this->process('review')->mountAction($this->shown('approve', $description))->assertActionNotMounted();

        $this->assertSame(DescriptionStatusEnum::Approved, $description->refresh()->status);
    }

    public function test_a_return_needs_a_remark_and_leads_back_to_the_command(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview);

        $this->process('review')
            ->callAction('return', ['remark' => ''])
            ->assertHasFormErrors(['remark' => 'required']);
        $this->process('review')
            ->callAction('return', ['remark' => 'Замало про кота'])
            ->assertSet('step', 'task');

        $this->assertSame(DescriptionStatusEnum::Returned, $description->refresh()->status);
        $this->assertSame('Замало про кота', $description->remark);
    }

    public function test_a_serious_problem_is_approved_only_through_a_confirmation(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview);
        $description->update(['problems' => [$this->problem('Розкрито фінал', true, 'хеш')]]);

        $this->process('review')
            ->mountAction($this->shown('approve', $description))
            ->assertActionMounted('approve')
            ->assertMountedActionModalSee('серйозні проблеми');
        $this->assertSame(DescriptionStatusEnum::InReview, $description->refresh()->status);

        $this->process('review')->callAction($this->shown('approve', $description));
        $this->assertSame(DescriptionStatusEnum::Approved, $description->refresh()->status);
    }

    public function test_a_text_can_be_rejected(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview);

        $this->process('review')->callAction('reject');

        $this->assertSame(DescriptionStatusEnum::Rejected, $description->refresh()->status);
    }

    public function test_a_text_that_changed_after_the_page_was_opened_is_neither_approved_nor_overwritten(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview);
        [$approve, $edit] = [$this->shown('approve', $description), $this->shown('edit', $description)];
        $page = $this->process('review');
        $description->update(['text' => 'Новий текст агента', 'problems' => [$this->problem('Розкрито фінал', true, 'хеш')]]);

        $page->callAction($approve)->assertNotified('Не вдалося')->assertSee('Новий текст агента');
        $this->process('review')->callAction($edit, ['text' => 'Моя правка старого тексту', 'names' => []])
            ->assertNotified('Не вдалося')
            ->assertActionMounted('edit');

        $this->assertSame(DescriptionStatusEnum::InReview, $description->refresh()->status);
        $this->assertSame('Новий текст агента', $description->text);
    }

    public function test_a_waiting_anime_can_be_removed_from_the_batch(): void
    {
        $queued = $this->description(DescriptionStatusEnum::Queued);
        $foreign = AnimeDescription::factory()->create();

        $this->process('progress')->callAction(TestAction::make('remove')->arguments(['description' => $queued->id]));
        $this->assertSame(DescriptionStatusEnum::Rejected, $queued->refresh()->status);

        $this->process('progress')->callAction(TestAction::make('remove')->arguments(['description' => $foreign->id]));
        $this->assertSame(DescriptionStatusEnum::Queued, $foreign->refresh()->status);
    }

    public function test_after_approval_the_next_anime_is_shown(): void
    {
        [$first, $second] = [$this->description(DescriptionStatusEnum::InReview), $this->description(DescriptionStatusEnum::InReview)];

        $page = $this->process('review')
            ->assertSet('description', $first->id)
            ->callAction($this->shown('approve', $first))
            ->assertSet('description', $second->id);
        $this->assertSame(DescriptionStatusEnum::Approved, $first->refresh()->status);
        $this->assertSame(auth()->id(), $first->reviewed_by);

        $page->callAction($this->shown('approve', $second))->assertSet('step', 'publish');
    }

    public function test_an_anime_from_an_unfinished_batch_is_hidden_until_asked_for_and_cannot_be_selected(): void
    {
        $anime = $this->anime(8, ukrainian: 1, synopsis: 'Plot.');
        $free = $this->anime(9, ukrainian: 1, synopsis: 'Plot.');
        app(SourceCounter::class)->rebuild();
        AnimeDescription::factory()->for($this->batch, 'batch')->for($anime)->create(['status' => DescriptionStatusEnum::InReview]);
        AnimeDescription::factory()->for($this->batch, 'batch')->for($free)->create(['status' => DescriptionStatusEnum::Rejected]);

        $page = Livewire::test(CreateDescriptionBatch::class)
            ->assertCanSeeTableRecords([$free])
            ->assertCanNotSeeTableRecords([$anime])
            ->filterTable('availability', 'busy')
            ->assertCanSeeTableRecords([$anime])
            ->assertCanNotSeeTableRecords([$free])
            ->assertSee("Партія № {$this->batch->id}: На перевірці");

        $this->assertFalse($page->instance()->getTable()->isRecordSelectable($page->instance()->getTableRecord((string) $anime->id)));
    }

    public function test_an_anime_taken_in_another_tab_is_named_instead_of_being_left_out(): void
    {
        $taken = $this->anime(8, ukrainian: 1, synopsis: 'Plot.');
        $free = $this->anime(9, ukrainian: 1, synopsis: 'Plot.');
        app(SourceCounter::class)->rebuild();
        $page = Livewire::test(CreateDescriptionBatch::class)->selectTableRecords([$taken->id, $free->id]);
        AnimeDescription::factory()->for($this->batch, 'batch')->for($taken)->create();

        $page->callAction(TestAction::make('createBatch')->table()->bulk())
            ->assertNotified(Notification::make()
                ->title('Партію не створено')
                ->body("Уже є в незавершеній партії: {$taken->title}.")
                ->danger());

        $this->assertSame(1, AnimeDescriptionBatch::query()->count());
    }

    public function test_an_approval_can_be_undone_before_publishing(): void
    {
        $description = $this->description(DescriptionStatusEnum::Approved);

        $this->process('publish')->callAction(TestAction::make('undoApproval')->arguments(['description' => $description->id]));

        $this->assertSame(DescriptionStatusEnum::InReview, $description->refresh()->status);
    }

    public function test_an_existing_text_is_replaced_only_while_it_is_the_one_on_the_page(): void
    {
        $description = $this->description(DescriptionStatusEnum::Approved, anime: ['synopsis_uk' => 'Наявний опис']);
        $replace = TestAction::make('replace')->arguments([
            'description' => $description->id,
            'hash' => app(TextChecker::class)->hash('Наявний опис'),
        ]);
        $page = $this->process('publish');
        $description->anime->update(['synopsis_uk' => 'Щойно змінений']);

        $page->callAction($replace)->assertNotified('Не опубліковано')->assertSee('Щойно змінений');
        $this->assertSame('Щойно змінений', $description->anime->refresh()->synopsis_uk);

        $description->anime->update(['synopsis_uk' => 'Наявний опис']);
        $this->process('publish')->callAction($replace);
        $this->assertSame($description->text, $description->anime->refresh()->synopsis_uk);
    }

    // Step 5

    public function test_batches_are_found_by_anime_and_by_unfinished_work(): void
    {
        $description = $this->description(DescriptionStatusEnum::Queued, anime: ['title' => 'Cat Detective']);
        $finished = AnimeDescription::factory()->written(DescriptionStatusEnum::Published)->create()->batch;

        Livewire::test(ListDescriptionBatches::class)
            ->searchTable('Cat Detective')
            ->assertCanSeeTableRecords([$description->batch])
            ->assertCanNotSeeTableRecords([$finished])
            ->searchTable('')
            ->filterTable('unfinished')
            ->assertCanSeeTableRecords([$description->batch])
            ->assertCanNotSeeTableRecords([$finished]);
    }

    public function test_eleven_anime_are_refused_instead_of_being_cut_to_ten(): void
    {
        $ids = [];
        foreach (range(20, 30) as $malId) {
            $ids[] = $this->anime($malId, ukrainian: 1, synopsis: 'Plot.')->id;
        }
        app(SourceCounter::class)->rebuild();

        Livewire::test(CreateDescriptionBatch::class)
            ->selectTableRecords($ids)
            ->callAction(TestAction::make('createBatch')->table()->bulk())
            ->assertNotified('Партію не створено');

        $this->assertSame(1, AnimeDescriptionBatch::query()->count());
    }

    public function test_list_shows_how_many_anime_are_in_each_state(): void
    {
        $this->description(DescriptionStatusEnum::InReview);
        $this->description(DescriptionStatusEnum::InReview);
        $this->description(DescriptionStatusEnum::Queued);

        Livewire::test(ListDescriptionBatches::class)
            ->assertCanSeeTableRecords([$this->batch])
            ->assertSee('На перевірці: 2')
            ->assertSee('У черзі: 1')
            ->assertSee('Продовжити');
    }

    public function test_long_silence_suggests_running_the_command_again(): void
    {
        $this->description(DescriptionStatusEnum::InProgress);
        $this->travel(16)->minutes();

        $this->process('progress')->assertSee('Схоже, роботу перервано')->assertSee("/describe-anime {$this->batch->id}");
    }

    public function test_only_anime_without_a_text_are_published_together(): void
    {
        $new = $this->description(DescriptionStatusEnum::Approved);
        $existing = $this->description(DescriptionStatusEnum::Approved, anime: ['synopsis_uk' => 'Наявний опис']);

        $this->process('publish')
            ->assertSee('Наявний опис')
            ->assertSee($existing->text)
            ->callAction('publishNew')
            ->assertNotified();

        $this->assertSame(DescriptionStatusEnum::Published, $new->refresh()->status);
        $this->assertSame(DescriptionStatusEnum::Approved, $existing->refresh()->status);
        $this->assertSame('Наявний опис', $existing->anime->synopsis_uk);
    }

    public function test_pages_are_closed_for_visitors_without_admin_rights(): void
    {
        $urls = [
            AnimeDescriptionBatchResource::getUrl('index'),
            AnimeDescriptionBatchResource::getUrl('create'),
            AnimeDescriptionBatchResource::getUrl('process', ['record' => $this->batch]),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs(User::factory()->create(['is_admin' => false]));

        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_progress_of_a_finished_batch_does_not_refresh(): void
    {
        $this->description(DescriptionStatusEnum::Published);

        $this->process('progress')->assertDontSeeHtml('wire:poll.10s');
    }

    public function test_progress_shows_stages_reasons_and_refreshes_itself(): void
    {
        $this->description(DescriptionStatusEnum::InProgress, ['stage' => DescriptionStageEnum::Writing]);
        $this->description(DescriptionStatusEnum::InsufficientData, ['failure_reason' => 'Невідомо, хто герой']);

        $this->process('progress')
            ->assertSee(DescriptionStageEnum::Writing->getLabel())
            ->assertSee('Невідомо, хто герой')
            ->assertSeeHtml('wire:poll.10s')
            ->assertDontSee('Схоже, роботу перервано');
    }

    // Step 4

    public function test_review_shows_facts_sources_and_problems_of_the_old_text(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview, [
            'sources' => [[
                'kind' => 'ukrainian', 'language' => 'uk', 'label' => 'Гуртом', 'url' => 'javascript:alert(1)',
                'text' => '<script>alert("джерело")</script>', 'relation' => null, 'also_used_for' => [],
            ]],
            'names' => [['use' => 'Мурко', 'who' => 'кіт, він', 'variants' => ['Murko']]],
            'problems' => [$this->problem('Стара проблема', false, 'інший хеш')],
        ]);

        $this->process('review')
            ->assertSee($description->text)
            ->assertSee('детектив шукає кота')
            ->assertSee('Мурко')
            ->assertSee('Стара проблема')
            ->assertSee('стосується попередньої версії')
            ->assertSee('<script>alert("джерело")</script>')
            ->assertDontSeeHtml('<script>alert("джерело")</script>')
            ->assertDontSeeHtml('javascript:alert');
    }

    public function test_review_tells_made_fixes_and_facts_about_earlier_parts_apart(): void
    {
        $fix = ['quote' => 'старе слово', 'replacement' => 'нове слово', 'applied' => true, 'fix' => 'Замінити'] + $this->problem('Незграбно', false, 'інший хеш');
        $this->description(DescriptionStatusEnum::InReview, [
            'facts' => [['text' => 'кіт утік', 'part' => 'before', 'sources' => [1]]],
            'problems' => [$fix],
        ]);

        $this->process('review')
            ->assertSee('Виправлено автоматично')
            ->assertSee('«старе слово» → «нове слово»')
            ->assertSee('передісторія')
            ->assertDontSee('стосується попередньої версії')
            ->assertDontSee('Порада:');
    }

    public function test_selected_anime_become_a_batch(): void
    {
        $anime = $this->anime(8, ukrainian: 1, synopsis: 'Plot.');
        app(SourceCounter::class)->rebuild();

        $page = Livewire::test(CreateDescriptionBatch::class)
            ->selectTableRecords([$anime->id])
            ->callAction(TestAction::make('createBatch')->table()->bulk());

        $batch = AnimeDescriptionBatch::query()->latest('id')->firstOrFail();
        $page->assertRedirect(AnimeDescriptionBatchResource::getUrl('process', ['record' => $batch, 'step' => 'task']));
        $this->assertSame([$anime->id], $batch->descriptions()->pluck('anime_id')->all());
        $this->assertSame(auth()->id(), $batch->user_id);
    }

    // Step 1

    public function test_selection_starts_with_undescribed_anime_that_have_most_sources(): void
    {
        $two = $this->anime(8, ukrainian: 1, synopsis: 'Plot.');
        $three = $this->anime(9, ukrainian: 2, synopsis: 'Plot.');
        $one = $this->anime(10, ukrainian: 0, synopsis: 'Plot.');
        $described = $this->anime(11, ukrainian: 2, synopsis: 'Plot.', ukrainianSynopsis: 'Опис');
        app(SourceCounter::class)->rebuild();

        Livewire::test(CreateDescriptionBatch::class)
            ->assertCanSeeTableRecords([$three, $two], inOrder: true)
            ->assertCanNotSeeTableRecords([$one, $described])
            ->filterTable('synopsis', 'exists')
            ->assertCanSeeTableRecords([$described])
            ->assertCanNotSeeTableRecords([$two, $three])
            ->filterTable('synopsis', 'missing')
            ->filterTable('sources', 1)
            ->assertCanSeeTableRecords([$one, $two, $three]);
    }

    public function test_sources_are_recounted_in_the_queue(): void
    {
        Bus::fake(RebuildSourceCountsJob::class);

        Livewire::test(CreateDescriptionBatch::class)->callAction('recount')->assertNotified();

        Bus::assertDispatchedTimes(RebuildSourceCountsJob::class, 1);
    }

    public function test_text_and_names_are_edited_in_place(): void
    {
        $description = $this->description(DescriptionStatusEnum::InReview, ['names' => [['use' => 'Мурко', 'who' => 'кіт', 'variants' => ['Murko']]]]);

        $this->process('review')
            ->callAction($this->shown('edit', $description), ['text' => 'Короткий текст', 'names' => [['use' => 'Мурчик', 'who' => 'кіт', 'variants' => ['Murko']]]])
            ->assertHasNoFormErrors()
            ->assertSet('description', $description->id);

        $description->refresh();
        $this->assertSame('Короткий текст', $description->text);
        $this->assertSame([['use' => 'Мурчик', 'who' => 'кіт', 'variants' => ['Murko']]], $description->names);
        $this->assertSame(['length'], array_column($description->problems ?? [], 'type'));
    }

    public function test_the_task_step_shows_the_command(): void
    {
        $this->description(DescriptionStatusEnum::Queued);

        $this->process('task')
            ->assertSeeInOrder(['1. Вибір', '2. Завдання', '3. Виконання', '4. Перевірка', '5. Публікація'])
            ->assertSee("/describe-anime {$this->batch->id}")->assertDontSeeHtml('wire:poll.10s');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $this->batch = AnimeDescriptionBatch::factory()->create();
    }

    private function anime(int $malId, int $ukrainian, ?string $synopsis, ?string $ukrainianSynopsis = null): Anime
    {
        $texts = array_map(static fn (int $number): array => ['text' => "Опис {$number}", 'sources' => ["toloka-{$number}"]], range(1, max(1, $ukrainian)));
        Storage::disk('local')->put("uk-data/anime/mal-{$malId}.json", (string) json_encode(['descriptions_uk' => $ukrainian > 0 ? $texts : []]));

        return Anime::factory()->create(['mal_id' => $malId, 'synopsis' => $synopsis, 'synopsis_uk' => $ukrainianSynopsis]);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $anime
     */
    private function description(DescriptionStatusEnum $status, array $attributes = [], array $anime = []): AnimeDescription
    {
        return AnimeDescription::factory()
            ->written($status)
            ->for($this->batch, 'batch')
            ->for(Anime::factory()->create($anime + ['aired_from' => '2015-01-01']))
            ->create($attributes);
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(string $comment, bool $serious, string $hash): array
    {
        return ['type' => 'spoiler', 'serious' => $serious, 'quote' => 'кота', 'comment' => $comment, 'fix' => '', 'origin' => 'agent', 'text_hash' => $hash];
    }

    private function process(?string $step): Testable
    {
        return Livewire::withQueryParams(array_filter(['step' => $step]))
            ->test(ProcessDescriptionBatch::class, ['record' => $this->batch->id]);
    }

    /**
     * The action as the page renders it: with the version of the text that the person sees.
     */
    private function shown(string $action, AnimeDescription $description): TestAction
    {
        return TestAction::make($action)->arguments(['version' => $description->refresh()->version()]);
    }
}
