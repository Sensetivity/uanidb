<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    private const array TABLES = ['anime_external_links', 'anime_person', 'character_voice', 'promotion_videos'];

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('is_manual');
            });
        }
    }

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->boolean('is_manual')->default(false)->comment('Added or changed by a person, so the MAL import keeps it');
            });
        }
    }
};
