<?php

namespace Tests\Feature\Filament;

use App\Domain\Help\Enums\HelpCategoryEnum;
use App\Filament\Resources\HelpArticles\HelpArticleResource;
use App\Filament\Resources\HelpArticles\Pages\CreateHelpArticle;
use App\Filament\Resources\HelpArticles\Pages\EditHelpArticle;
use App\Filament\Resources\HelpArticles\Pages\ListHelpArticles;
use App\Filament\Resources\HelpArticles\Pages\ViewHelpArticle;
use App\Models\HelpArticle;
use App\Models\User;
use Database\Seeders\HelpArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HelpArticleResourceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    public function test_article_can_be_created_and_edited(): void
    {
        Livewire::test(CreateHelpArticle::class)
            ->fillForm(['title' => 'Порядок імпорту', 'category' => HelpCategoryEnum::Import, 'body' => '## Кроки', 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $article = HelpArticle::query()->sole();
        $this->assertSame(HelpCategoryEnum::Import, $article->category);

        Livewire::test(EditHelpArticle::class, ['record' => $article->id])
            ->fillForm(['title' => 'Як іде імпорт'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Як іде імпорт', $article->refresh()->title);
    }

    public function test_article_page_links_only_to_published_articles_of_the_same_category(): void
    {
        $article = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Import]);
        $neighbour = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Import]);
        $draft = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Import, 'is_published' => false]);
        $other = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Translation]);

        Livewire::test(ViewHelpArticle::class, ['record' => $article->id])
            ->assertSeeHtml(HelpArticleResource::getUrl('view', ['record' => $neighbour]))
            ->assertDontSee([$draft->title, $other->title]);
    }

    public function test_article_page_shows_formatted_text_and_its_last_editor(): void
    {
        $article = HelpArticle::factory()->create(['body' => "## Кроки\n\n<script>alert(1)</script>"]);
        $article->update(['title' => 'Порядок імпорту']);

        Livewire::test(ViewHelpArticle::class, ['record' => $article->id])
            ->assertSee(['Порядок імпорту', $this->admin->name])
            ->assertSeeHtml('Кроки</h2>')
            ->assertDontSeeHtml('<script>alert(1)</script>');
    }

    public function test_list_can_be_searched_by_text_and_filtered_by_category(): void
    {
        $import = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Import, 'body' => 'Черга imports']);
        $translation = HelpArticle::factory()->create(['category' => HelpCategoryEnum::Translation, 'body' => 'Ліміт DeepL']);

        Livewire::test(ListHelpArticles::class)
            ->assertCanSeeTableRecords([$import, $translation])
            ->searchTable('DeepL')
            ->assertCanSeeTableRecords([$translation])
            ->assertCanNotSeeTableRecords([$import])
            ->searchTable('')
            ->filterTable('category', HelpCategoryEnum::Import->value)
            ->assertCanSeeTableRecords([$import])
            ->assertCanNotSeeTableRecords([$translation]);
    }

    public function test_required_fields_are_validated(): void
    {
        Livewire::test(CreateHelpArticle::class)
            ->fillForm(['title' => null, 'category' => null, 'body' => null])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'category' => 'required', 'body' => 'required']);
    }

    public function test_seeder_keeps_edited_and_deleted_articles(): void
    {
        $this->seed(HelpArticleSeeder::class);
        $count = HelpArticle::query()->count();
        $edited = HelpArticle::query()->oldest('id')->firstOrFail();
        $edited->update(['body' => 'Мій текст']);
        $deleted = HelpArticle::query()->latest('id')->firstOrFail();
        $deleted->delete();

        $this->seed(HelpArticleSeeder::class);

        $this->assertGreaterThan(1, $count);
        $this->assertSame('Мій текст', $edited->refresh()->body);
        $this->assertSoftDeleted($deleted);
        $this->assertSame($count, HelpArticle::query()->withTrashed()->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
