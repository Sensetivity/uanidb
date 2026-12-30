<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Enums\DescriptionStageEnum;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\PrimaryTitle;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DescriptionCommandsTest extends TestCase
{
    use RefreshDatabase;

    private const COPIED = 'старий детектив шукає рудого кота';

    private AnimeDescriptionBatch $batch;
    private AnimeDescription $description;

    public function test_a_batch_goes_from_the_list_to_review(): void
    {
        $this->assertSame([
            'batch' => $this->batch->id,
            'items' => [['mal_id' => 7, 'title' => 'Cat Detective', 'status' => 'queued', 'needs_facts' => true]],
        ], $this->answer('descriptions:prepare', ['batch' => $this->batch->id]));

        $start = $this->start();
        $this->assertSame(['dir' => "storage/app/ai-descriptions/{$this->batch->id}/mal-7/1", 'needs_facts' => true], $start);
        $this->assertSame(DescriptionStatusEnum::InProgress, $this->description->refresh()->status);

        $this->putFile('facts.json', $this->facts());
        $this->putFile('draft-1.json', ['description' => $this->text(), 'note' => '']);
        $stage = $this->stage('checking', 1);
        $this->assertSame(['stage' => 'checking', 'text_hash' => $this->hash($this->text()), 'problems' => []], $stage);
        $this->assertSame(DescriptionStageEnum::Checking, $this->description->refresh()->stage);

        $light = ['type' => 'language', 'serious' => false, 'quote' => 'кіт', 'comment' => 'Повтор', 'fix' => 'Замінити'];
        $this->putFile('review-1.json', $this->review($this->text(), [$light]));
        $result = $this->submit(['--draft' => 1]);

        $this->assertTrue($result['accepted']);
        $this->assertSame('in_review', $result['status']);
        $this->description->refresh();
        $this->assertSame(DescriptionStatusEnum::InReview, $this->description->status);
        $this->assertNull($this->description->stage);
        $this->assertSame($this->text(), $this->description->text);
        $this->assertSame($this->text(), $this->description->generated_text);
        $this->assertSame($this->facts()['facts'], $this->description->facts);
        $this->assertSame($this->facts()['names'], $this->description->names);
        $this->assertSame(['Рік події різний'], $this->description->conflicts);
        $this->assertSame(['agent'], array_column($this->description->problems ?? [], 'origin'));
        $this->assertSame($this->hash($this->text()), $this->description->problems[0]['text_hash'] ?? null);
    }

    #[TestWith(["```json\n{\"description\":\"Текст\"}\n```"])]
    #[TestWith(['{"note":"без опису"}'])]
    #[TestWith(['"рядок"'])]
    #[TestWith([null])]
    public function test_a_broken_or_missing_draft_is_refused_by_file_name(?string $content): void
    {
        $this->prepareFiles();
        $path = $this->path('1/draft-1.json');
        $content === null ? Storage::disk('local')->delete($path) : Storage::disk('local')->put($path, $content);

        $this->assertRefused('draft-1.json', ['--draft' => 1]);
    }

    public function test_a_failure_returns_the_anime_to_the_queue(): void
    {
        $this->start();

        $this->assertSame('queued', $this->submit(['--failed' => 'Немає JSON'])['status']);
        $this->assertSame(DescriptionStatusEnum::Queued, $this->description->refresh()->status);
        $this->assertSame('Немає JSON', $this->description->failure_reason);
    }

    public function test_a_file_with_a_byte_order_mark_is_accepted(): void
    {
        $this->prepareFiles();
        $path = $this->path('1/draft-1.json');
        Storage::disk('local')->put($path, "\xEF\xBB\xBF" . Storage::disk('local')->get($path));

        $this->assertTrue($this->submit(['--draft' => 1])['accepted']);
    }

    public function test_a_light_fix_is_made_without_the_writer(): void
    {
        $text = "Старий слідчий береться за справу. {$this->text()}";
        $light = ['type' => 'language', 'serious' => false, 'comment' => 'Незграбно', 'fix' => 'Замінити'];
        $this->prepareFiles($text);
        $this->putFile('review-1.json', $this->review($text, [
            ['quote' => 'Старий слідчий', 'replacement' => 'Досвідчений слідчий'] + $light,
            ['quote' => 'за справу. Приватний', 'replacement' => 'за справу. А ' . self::COPIED . '. Приватний'] + $light,
        ]));

        $result = $this->submit(['--draft' => 1]);

        $fixed = "Досвідчений слідчий береться за справу. {$this->text()}";
        $this->assertTrue($result['accepted']);
        $this->assertSame([true, false], array_column($result['problems'], 'applied'));
        $this->assertSame($fixed, $this->description->refresh()->text);
        $this->assertSame($text, $this->description->generated_text);
        $this->assertSame([$this->hash($fixed), $this->hash($fixed)], array_column($this->description->problems ?? [], 'text_hash'));
    }

    public function test_a_retold_earlier_part_stops_the_text(): void
    {
        $this->prepareFiles();
        $this->putFile('review-1.json', $this->review($this->text(), [
            ['type' => 'retelling', 'serious' => true, 'quote' => 'слідчий', 'comment' => 'Це вже було', 'fix' => 'Почати з нового'],
            ['type' => 'language', 'serious' => false, 'quote' => 'Приватний', 'comment' => 'Слово', 'fix' => '', 'replacement' => 'Інший'],
        ]));

        $this->assertSame(['retelling'], array_column($this->submit(['--draft' => 1])['problems'], 'type'));

        $this->submit(['--draft' => 1, '--with-problems' => true]);
        $this->assertSame($this->text(), $this->description->refresh()->text);
    }

    public function test_a_returned_text_starts_with_the_saved_facts(): void
    {
        $this->description->update([
            'status' => DescriptionStatusEnum::Returned,
            // Saved before the facts were divided into old and new ones.
            'facts' => [['text' => 'детектив шукає кота', 'sources' => [1, 2]]],
            'names' => [['use' => 'Мурчик', 'who' => 'кіт, він', 'variants' => []]],
            'conflicts' => [],
            'text' => 'Попередній текст',
            'remark' => 'Замало про кота',
        ]);

        $this->assertFalse($this->start()['needs_facts']);

        $facts = $this->readJson('1/facts.json');
        $this->assertSame('Мурчик', $facts['names'][0]['use']);
        $this->assertSame($this->facts()['facts'], $facts['facts']);
        $this->assertTrue($facts['enough']);
        $this->assertSame('Попередній текст', $this->readJson('1/task.json')['previous_text']);
        $this->assertSame('Замало про кота', $this->readJson('1/task.json')['remark']);
    }

    public function test_a_review_of_another_text_is_refused(): void
    {
        $this->prepareFiles();
        $this->putFile('review-1.json', $this->review('Зовсім інший текст'));

        $this->assertRefused('review-1.json', ['--draft' => 1, '--with-problems' => true]);
    }

    public function test_a_serious_problem_needs_the_with_problems_flag(): void
    {
        $serious = ['type' => 'spoiler', 'serious' => true, 'quote' => 'кіт', 'comment' => 'Розвʼязка', 'fix' => 'Прибрати'];
        $this->prepareFiles();
        $this->putFile('review-1.json', $this->review($this->text(), [$serious]));

        $refused = $this->submit(['--draft' => 1]);

        $this->assertFalse($refused['accepted']);
        $this->assertSame(['spoiler'], array_column($refused['problems'], 'type'));
        $this->assertSame(DescriptionStatusEnum::InProgress, $this->description->refresh()->status);
        $this->assertTrue($this->submit(['--draft' => 1, '--with-problems' => true])['accepted']);
        $this->assertSame(['spoiler'], array_column($this->description->refresh()->problems ?? [], 'type'));
    }

    public function test_an_anime_removed_during_the_work_stays_rejected(): void
    {
        $this->prepareFiles();
        DescriptionState::move($this->description, DescriptionStatusEnum::Rejected);

        $this->assertRefused('Відхилено', ['--draft' => 1]);
        $this->assertSame(DescriptionStatusEnum::Rejected, $this->description->refresh()->status);
        $this->assertNull($this->description->text);
    }

    public function test_an_assumed_season_is_not_passed(): void
    {
        Storage::disk('local')->put('uk-data/anime/mal-7.json', (string) json_encode(['season' => 1, 'season_assumed' => true]));

        $this->start();

        $this->assertNull($this->readJson('1/task.json')['season']);
    }

    public function test_an_interrupted_run_continues_in_a_new_folder(): void
    {
        $this->start();
        $this->putFile('facts.json', $this->facts());

        $this->assertSame(['in_progress'], array_column($this->answer('descriptions:prepare', ['batch' => $this->batch->id])['items'], 'status'));
        $this->assertStringEndsWith('/mal-7/2', $this->start()['dir']);
        $this->assertSame($this->facts(), $this->readJson('1/facts.json'));
        Storage::disk('local')->assertMissing("ai-descriptions/{$this->batch->id}/mal-7/2/facts.json");
    }

    public function test_copied_and_short_text_is_noticed_without_the_agent(): void
    {
        $text = 'Тут ' . self::COPIED . '.';
        $this->prepareFiles($text);

        $this->assertEqualsCanonicalizing(['length', 'copied'], array_column($this->stage('checking', 1)['problems'], 'type'));
        $this->assertFalse($this->submit(['--draft' => 1])['accepted']);
    }

    /**
     * @param array<string, mixed> $wrong
     */
    #[TestWith([['sources' => [3]]])]
    #[TestWith([['part' => 'old']])]
    #[TestWith([['part' => null]])]
    public function test_facts_with_unknown_sources_or_part_are_refused(array $wrong): void
    {
        $this->prepareFiles();
        $this->putFile('facts.json', ['facts' => [$wrong + $this->facts()['facts'][0]]] + $this->facts());

        $this->assertRefused('facts.json', ['--draft' => 1]);
    }

    public function test_names_of_a_finished_part_reach_the_next_one(): void
    {
        $next = AnimeDescription::factory()->for($this->batch, 'batch')
            ->for(Anime::factory()->create(['mal_id' => 8, 'aired_from' => '2018-01-01']))->create();
        $next->anime->relatedAnime()->attach($this->description->anime, ['relation_type' => AnimeRelationEnum::PREQUEL]);
        $this->assertSame([7, 8], array_column($this->answer('descriptions:prepare', ['batch' => $this->batch->id])['items'], 'mal_id'));
        $this->prepareFiles();
        $this->submit(['--draft' => 1]);

        $this->answer('descriptions:start', ['batch' => $this->batch->id, 'malId' => 8]);

        $task = json_decode((string) Storage::disk('local')->get("ai-descriptions/{$this->batch->id}/mal-8/1/task.json"), true);
        $this->assertSame(['Мурко'], array_column($task['glossary'], 'use'));
    }

    public function test_source_numbers_written_as_strings_are_saved_as_numbers(): void
    {
        $this->prepareFiles();
        $this->putFile('facts.json', ['facts' => [['text' => 'факт', 'part' => 'new', 'sources' => ['1', '2']]]] + $this->facts());

        $this->assertTrue($this->submit(['--draft' => 1])['accepted']);
        $this->assertSame([1, 2], $this->description->refresh()->facts[0]['sources'] ?? null);
    }

    public function test_task_file_describes_the_anime(): void
    {
        Storage::disk('local')->put('uk-data/anime/mal-7.json', (string) json_encode([
            'season' => 2, 'season_assumed' => false, 'titles_uk' => [['text' => 'Кіт і детектив', 'sources' => ['toloka-1']]],
        ]));
        $previous = Anime::factory()->create(['title' => 'Cat Detective Zero', 'synopsis_uk' => 'Детектив знаходить першого кота.']);
        $this->description->anime->relatedAnime()->attach($previous, ['relation_type' => AnimeRelationEnum::PREQUEL]);
        $this->description->anime->titles()->create(['title' => 'Котячий детектив', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);

        $this->start();
        $task = $this->readJson('1/task.json');

        $this->assertSame('Котячий детектив', $task['title']);
        $this->assertSame('Cat Detective', $task['title_original']);
        $this->assertSame(['Кіт і детектив'], $task['titles_uk_variants']);
        $this->assertSame(2015, $task['year']);
        $this->assertSame(2, $task['season']);
        $this->assertSame('sequel', $task['continuation']);
        $this->assertSame(['Cat Detective Zero'], $task['previous_titles']);
        $this->assertSame([['title' => 'Cat Detective Zero', 'text' => 'Детектив знаходить першого кота.']], $task['previous_texts']);
        $this->assertSame([1, 2], array_column($task['sources'], 'number'));
        $this->assertSame([], $task['glossary']);
        $this->assertNull($task['previous_text']);
        $this->assertNull($task['remark']);
        $this->assertSame(array_diff_key($task, ['sources' => true]), $this->readJson('1/brief.json'));
    }

    public function test_task_uses_the_marked_title(): void
    {
        $titles = $this->description->anime->titles();
        $titles->create(['title' => 'Котячий детектив', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Official]);
        app(PrimaryTitle::class)->mark($titles->create(['title' => 'Кіт-детектив', 'language' => 'uk', 'source' => AnimeTitleTypeEnum::Syn]));

        $this->start();

        $this->assertSame('Кіт-детектив', $this->readJson('1/task.json')['title']);
    }

    public function test_too_few_facts_finish_the_anime_without_a_draft(): void
    {
        $this->start();
        $this->putFile('facts.json', ['facts' => [], 'enough' => false, 'missing' => 'Невідомо, хто герой'] + $this->facts());

        $this->assertSame('insufficient_data', $this->submit([])['status']);
        $this->assertSame(DescriptionStatusEnum::InsufficientData, $this->description->refresh()->status);
        $this->assertSame('Невідомо, хто герой', $this->description->failure_reason);
    }

    public function test_unknown_batch_anime_and_stage_are_refused(): void
    {
        $this->assertArrayHasKey('error', $this->answer('descriptions:prepare', ['batch' => 999], 1));
        $this->assertArrayHasKey('error', $this->answer('descriptions:start', ['batch' => $this->batch->id, 'malId' => 999], 1));
        $this->start();
        $this->assertArrayHasKey('error', $this->answer('descriptions:stage', ['batch' => $this->batch->id, 'malId' => 7, 'stage' => 'sleeping'], 1));
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $source = ['kind' => 'ukrainian', 'language' => 'uk', 'label' => 'Гуртом', 'url' => null, 'relation' => null, 'also_used_for' => []];
        $this->batch = AnimeDescriptionBatch::factory()->create();
        $this->description = AnimeDescription::factory()
            ->for($this->batch, 'batch')
            ->for(Anime::factory()->create(['mal_id' => 7, 'title' => 'Cat Detective', 'aired_from' => '2015-04-01']))
            ->create(['sources' => [
                ['text' => 'Колись ' . self::COPIED . ' без хвоста.'] + $source,
                ['text' => 'A detective looks for a cat.', 'kind' => 'mal', 'language' => 'en', 'label' => 'MyAnimeList'] + $source,
            ]]);
    }

    /**
     * Run a command that answers with one line of JSON.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function answer(string $command, array $arguments, int $exitCode = 0): array
    {
        $actualCode = Artisan::call($command, $arguments);
        $output = Artisan::output();

        $this->assertSame($exitCode, $actualCode, $output);

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertRefused(string $reason, array $options): void
    {
        $before = $this->description->refresh()->status;
        $result = $this->submit($options, 1);

        $this->assertStringContainsString($reason, $result['error'] ?? '');
        $this->assertSame($before, $this->description->refresh()->status);
    }

    /**
     * @return array<string, mixed>
     */
    private function facts(): array
    {
        return [
            'facts' => [['text' => 'детектив шукає кота', 'part' => 'new', 'sources' => [1, 2]]],
            'spoilers' => [],
            'names' => [['use' => 'Мурко', 'who' => 'кіт, він', 'variants' => ['Murko']]],
            'conflicts' => ['Рік події різний'],
            'enough' => true,
            'missing' => '',
        ];
    }

    private function hash(string $text): string
    {
        return app(TextChecker::class)->hash($text);
    }

    private function path(string $file): string
    {
        return "ai-descriptions/{$this->batch->id}/mal-7/{$file}";
    }

    private function prepareFiles(?string $text = null): void
    {
        $text ??= $this->text();
        $this->start();
        $this->putFile('facts.json', $this->facts());
        $this->putFile('draft-1.json', ['description' => $text, 'note' => '']);
        $this->putFile('review-1.json', $this->review($text));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function putFile(string $file, array $data): void
    {
        Storage::disk('local')->put($this->path("1/{$file}"), (string) json_encode($data));
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        return json_decode((string) Storage::disk('local')->get($this->path($file)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    private function review(string $text, array $problems = []): array
    {
        return ['text_hash' => $this->hash($text), 'claims' => 3, 'supported' => 3, 'problems' => $problems, 'ok' => $problems === []];
    }

    /**
     * @return array<string, mixed>
     */
    private function stage(string $stage, int $draft): array
    {
        return $this->answer('descriptions:stage', ['batch' => $this->batch->id, 'malId' => 7, 'stage' => $stage, '--draft' => $draft]);
    }

    /**
     * @return array<string, mixed>
     */
    private function start(): array
    {
        return $this->answer('descriptions:start', ['batch' => $this->batch->id, 'malId' => 7]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function submit(array $options, int $exitCode = 0): array
    {
        return $this->answer('descriptions:submit', ['batch' => $this->batch->id, 'malId' => 7] + $options, $exitCode);
    }

    private function text(): string
    {
        return trim(str_repeat('Приватний слідчий береться за дивну справу. ', 6));
    }
}
