<?php

namespace Tests\Feature\AnimeDescriptions;

use App\Domain\Help\Enums\HelpCategoryEnum;
use App\Models\HelpArticle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UpdateHelpArticlesTest extends TestCase
{
    use RefreshDatabase;

    /** The part of the old article that the new one replaces. */
    private const OLD_ENDING = 'Команди `uk-data` збирають дані з Гуртом, Glass Moon, AniTube, Вікіпедії та ANN у файли JSON. До бази й на сайт вони поки не потрапляють.';

    public function test_a_deleted_article_stays_as_it_is(): void
    {
        $article = $this->article($this->oldBody());
        $article->delete();

        $this->migrate();

        $this->assertSame($this->oldBody(), HelpArticle::withTrashed()->findOrFail($article->id)->body);
    }

    public function test_an_edited_article_stays_as_it_is(): void
    {
        $body = $this->oldBody() . "\nМоя примітка";
        $article = $this->article($body);

        $this->migrate();

        $this->assertSame($body, $article->refresh()->body);
    }

    #[TestWith(["\n"])]
    #[TestWith(["\r\n"])]
    public function test_an_untouched_article_gets_the_new_text(string $lineEnding): void
    {
        $article = $this->article(str_replace("\n", $lineEnding, $this->oldBody()));

        $this->migrate();
        $this->assertSame($this->newBody(), $article->refresh()->body);

        $updatedAt = $article->updated_at;
        $this->travel(1)->hours();
        $this->migrate();
        $this->assertEquals($updatedAt, $article->refresh()->updated_at);
    }

    private function article(string $body): HelpArticle
    {
        return HelpArticle::query()->create([
            'slug' => 'data-sources',
            'title' => 'Звідки беруться дані',
            'category' => HelpCategoryEnum::Import,
            'body' => $body,
        ]);
    }

    private function migrate(): void
    {
        /** @var Migration&object{up: callable} $migration */
        $migration = require database_path('migrations/2026_12_28_200300_update_help_articles_about_ai_descriptions.php');
        $migration->up();
    }

    private function newBody(): string
    {
        return str_replace("\r\n", "\n", File::get(database_path('seeders/help/data-sources.md')));
    }

    private function oldBody(): string
    {
        return strstr($this->newBody(), 'Команди `uk-data`', true) . self::OLD_ENDING . "\n";
    }
}
