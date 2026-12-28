<?php

use App\Models\HelpArticle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

return new class () extends Migration
{
    /** Hashes of the standard texts that this migration replaces. */
    private const OLD_TEXTS = [
        'commands' => '9205e7f1552823c88341d17303f434d05bdde41ab8d232595e500840514e88af',
        'data-sources' => '4561b4a7fee474d94c49bf5f397fe68f290ce6c064a9a4fb8d5fb3a047234c74',
        'translation' => 'd0a3ab747939664e23e6ad1b5b8bdd57d780f70dc435fd00b01e4ae9a2a2ba3f',
    ];

    /**
     * The seeder never changes existing articles. Edited and deleted ones stay as they are.
     */
    public function up(): void
    {
        foreach (HelpArticle::query()->whereIn('slug', array_keys(self::OLD_TEXTS))->get() as $article) {
            if (hash('sha256', str_replace("\r\n", "\n", $article->body)) === self::OLD_TEXTS[$article->slug]) {
                $article->update(['body' => File::get(database_path("seeders/help/{$article->slug}.md"))]);
            }
        }
    }
};
