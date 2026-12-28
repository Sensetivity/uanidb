<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Livewire\Anime\AnimeTabs;
use App\Models\Anime;
use App\Models\AnimeDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PublicDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'Опис створено за допомогою ШІ та перевірено редактором';

    public function test_an_ordinary_description_has_no_mark(): void
    {
        $anime = Anime::factory()->create(['synopsis_uk' => 'Звичайний опис']);

        Livewire::test(AnimeTabs::class, ['anime' => $anime])->assertSee('Звичайний опис')->assertDontSee(self::MARK);
    }

    public function test_sources_without_a_fact_are_not_named(): void
    {
        $this->page([1])
            ->assertSee(self::MARK)
            ->assertDontSee('Anime News Network')
            ->assertDontSee('Вікіпедія')
            ->assertDontSee('Гуртом');
    }

    public function test_used_ann_and_wikipedia_are_named_with_links(): void
    {
        $this->page([1, 2, 3])
            ->assertSee(self::MARK)
            ->assertSee('Anime News Network')
            ->assertSeeHtml('href="https://www.animenewsnetwork.com/encyclopedia/anime.php?id=1"')
            ->assertSee('Вікіпедія')
            ->assertSeeHtml('href="https://uk.wikipedia.org/wiki/Name"')
            ->assertDontSee('Гуртом');
    }

    /**
     * @param list<int> $usedSources
     */
    private function page(array $usedSources): Testable
    {
        $source = ['language' => 'uk', 'text' => 'Текст', 'relation' => null, 'also_used_for' => []];
        $description = AnimeDescription::factory()->written()->create([
            'sources' => [
                ['kind' => 'ukrainian', 'label' => 'Гуртом', 'url' => 'https://toloka.to/t1'] + $source,
                ['kind' => 'ann', 'label' => 'Anime News Network', 'url' => 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id=1'] + $source,
                ['kind' => 'wikipedia', 'label' => 'Вікіпедія', 'url' => 'https://uk.wikipedia.org/wiki/Name'] + $source,
            ],
            'facts' => [['text' => 'факт', 'sources' => $usedSources], ['text' => 'інший факт', 'sources' => $usedSources]],
        ]);
        $description->anime->update(['synopsis_uk' => $description->text, 'synopsis_uk_description_id' => $description->id]);

        return Livewire::test(AnimeTabs::class, ['anime' => $description->anime->refresh()]);
    }
}
