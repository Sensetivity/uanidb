<?php

namespace Database\Seeders;

use App\Domain\Help\Enums\HelpCategoryEnum;
use App\Models\HelpArticle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class HelpArticleSeeder extends Seeder
{
    private const ARTICLES = [
        'import-order' => ['Як аніме потрапляє в базу', HelpCategoryEnum::Import],
        'data-sources' => ['Звідки беруться дані', HelpCategoryEnum::Import],
        'resync' => ['Повторна синхронізація', HelpCategoryEnum::Import],
        'import-errors' => ['Що робити, коли імпорт не вдався', HelpCategoryEnum::Import],
        'translation' => ['Як працює переклад', HelpCategoryEnum::Translation],
        'queues-and-schedule' => ['Черги та розклад', HelpCategoryEnum::Maintenance],
        'commands' => ['Команди: коли яку запускати', HelpCategoryEnum::Maintenance],
    ];

    /**
     * Add the basic articles. Edited and deleted ones stay as they are.
     */
    public function run(): void
    {
        $order = 0;

        foreach (self::ARTICLES as $slug => [$title, $category]) {
            HelpArticle::query()->withTrashed()->firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'category' => $category,
                'body' => File::get(database_path("seeders/help/{$slug}.md")),
                'sort_order' => ++$order,
            ]);
        }
    }
}
