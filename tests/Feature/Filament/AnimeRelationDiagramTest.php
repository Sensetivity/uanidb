<?php

namespace Tests\Feature\Filament;

use App\Domain\Catalog\AnimeRelations;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Models\Anime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnimeRelationDiagramTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_incoming_sequel_does_not_restore_a_manually_removed_prequel(): void
    {
        [$first, $second] = Anime::factory()->count(2)->create();
        $relations = app(AnimeRelations::class);
        $relations->save($first, $second->id, AnimeRelationEnum::SEQUEL, true);
        $relations->remove($second, $first, false);

        Livewire::withQueryParams(['diagram' => '1'])->test(ViewAnime::class, ['record' => $second->id])
            ->assertSee('Пов’язаних аніме ще немає.')
            ->assertDontSee($first->title);
    }

    public function test_chronology_does_not_guess_between_two_continuations_of_the_next_part(): void
    {
        [$root, $next, $first, $second] = Anime::factory()->count(4)->create();
        $root->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $next->relatedAnime()->attach([$first->id, $second->id], ['relation_type' => AnimeRelationEnum::SEQUEL]);

        Livewire::test(ViewAnime::class, ['record' => $root->id])
            ->assertSee($next->title)
            ->assertDontSee($first->title)
            ->assertDontSee($second->title);
    }

    public function test_chronology_previews_the_third_part_and_shows_all_direct_links(): void
    {
        $root = Anime::factory()->create();
        $next = Anime::factory()->create();
        $third = Anime::factory()->create();
        $fourth = Anime::factory()->create();
        $extras = Anime::factory()->count(10)->create();
        $root->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $root->relatedAnime()->attach($extras->modelKeys(), ['relation_type' => AnimeRelationEnum::SIDE_STORY]);
        $next->relatedAnime()->attach($third, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $third->relatedAnime()->attach($fourth, ['relation_type' => AnimeRelationEnum::SEQUEL]);

        Livewire::test(ViewAnime::class, ['record' => $root->id])
            ->assertSee('Хронологія')
            ->assertSee('Діаграма')
            ->assertSeeHtmlInOrder(['Поточне аніме', e($next->title), e($third->title)])
            ->assertSeeHtml(AnimeResource::getUrl('view', ['record' => $third]))
            ->assertSee($extras->pluck('title')->all())
            ->assertDontSee($fourth->title)
            ->assertDontSee('Переглянути всі зв’язки');
    }

    public function test_diagram_includes_the_final_part_and_one_way_links_from_the_middle(): void
    {
        $chain = Anime::factory()->count(7)->create();
        foreach ($chain->skip(1) as $index => $part) {
            $chain[$index - 1]->relatedAnime()->attach($part, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        }

        $recap = Anime::factory()->create();
        $chain[0]->relatedAnime()->attach($recap, ['relation_type' => AnimeRelationEnum::SUMMARY]);
        $recap->relatedAnime()->attach($chain[5], ['relation_type' => AnimeRelationEnum::FULL_STORY]);

        foreach ([$chain[0], $chain[3]] as $current) {
            Livewire::withQueryParams(['diagram' => '1'])->test(ViewAnime::class, ['record' => $current->id])
                ->assertSet('showRelationDiagram', true)
                ->assertSeeHtmlInOrder($chain->map(fn (Anime $part): string => 'data-part="' . $part->id . '"')->all())
                ->assertSee($recap->title)
                ->assertDontSeeHtml('data-part="' . $recap->id . '"');
        }
    }

    public function test_diagram_separates_side_stories_from_the_main_sequence_and_switches_back(): void
    {
        [$root, $next, $ova, $final, $deleted, $previous] = Anime::factory()->count(6)->create();
        $root->relatedAnime()->attach($previous, ['relation_type' => AnimeRelationEnum::PREQUEL]);
        $root->relatedAnime()->attach($next, ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $root->relatedAnime()->attach($ova, ['relation_type' => AnimeRelationEnum::SIDE_STORY]);
        $next->relatedAnime()->attach($root, ['relation_type' => AnimeRelationEnum::PREQUEL]);
        $next->relatedAnime()->attach([$final->id, $deleted->id], ['relation_type' => AnimeRelationEnum::SEQUEL]);
        $ova->relatedAnime()->attach($final, ['relation_type' => AnimeRelationEnum::PARENT_STORY]);
        $deleted->delete();

        $page = Livewire::test(ViewAnime::class, ['record' => $root->id])
            ->assertOk()
            ->assertSee('Діаграма')
            ->assertDontSee($final->title)
            ->set('showRelationDiagram', true)
            ->assertSee('Поточне аніме')
            ->assertSeeHtml('id="anime-links"')
            ->assertSee('Побічна історія')
            ->assertSee($ova->title)
            ->assertSee($next->title)
            ->assertSee($final->title)
            ->assertDontSee($deleted->title)
            ->assertSeeHtml(AnimeResource::getUrl('view', ['record' => $final, 'diagram' => 1]) . '#anime-links')
            ->assertSeeHtmlInOrder([
                'data-part="' . $previous->id . '"', 'data-part="' . $root->id . '"',
                'data-part="' . $next->id . '"', 'data-part="' . $final->id . '"',
            ])
            ->assertDontSeeHtml('data-part="' . $ova->id . '"');

        $this->assertSame(4, substr_count($page->html(), 'data-part="'));

        $page->set('showRelationDiagram', false)
            ->assertSeeHtmlInOrder(['Передісторія', 'Поточне аніме', 'Продовження'])
            ->assertDontSee($final->title);
    }

    public function test_diagram_with_no_links_shows_an_empty_state(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->set('showRelationDiagram', true)
            ->assertSee('Пов’язаних аніме ще немає.')
            ->assertDontSee('Основна лінія');
    }

    public function test_parallel_sequels_are_not_presented_as_successive_parts(): void
    {
        [$root, $first, $second] = Anime::factory()->count(3)->create();
        $root->relatedAnime()->attach([$first->id, $second->id], ['relation_type' => AnimeRelationEnum::SEQUEL]);

        Livewire::test(ViewAnime::class, ['record' => $root->id])
            ->set('showRelationDiagram', true)
            ->assertSee($first->title)
            ->assertSee($second->title)
            ->assertDontSeeHtml('data-part="' . $first->id . '"')
            ->assertDontSeeHtml('data-part="' . $second->id . '"');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }
}
