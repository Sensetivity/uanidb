<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        foreach (['characters', 'people'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(['details_synced_at']);
                $table->dropColumn('details_synced_at');
            });
        }
    }

    public function up(): void
    {
        foreach (['characters', 'people'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->timestamp('details_synced_at')->nullable()->after('source_image_url')->index();
            });
        }
    }
};
