<?php

use App\Models\HelpArticle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

return new class () extends Migration
{
    /** Hash of the standard text that this migration replaces. */
    private const OLD_TEXT = '64ab2edbfb47025ce5d344d1699d0e05b79a27a997efc9d9e2ec384b455e1007';

    private const SLUG = 'queues-and-schedule';

    /**
     * The seeder never changes existing articles. Edited and deleted ones stay as they are.
     */
    public function up(): void
    {
        $article = HelpArticle::query()->where('slug', self::SLUG)->first();

        if ($article && hash('sha256', str_replace("\r\n", "\n", $article->body)) === self::OLD_TEXT) {
            $article->update(['body' => File::get(database_path('seeders/help/' . self::SLUG . '.md'))]);
        }
    }
};
