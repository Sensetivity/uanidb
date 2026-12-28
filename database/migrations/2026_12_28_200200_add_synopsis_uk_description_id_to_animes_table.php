<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('synopsis_uk_description_id');
        });
    }

    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->foreignId('synopsis_uk_description_id')
                ->nullable()
                ->after('synopsis_uk')
                ->constrained('anime_descriptions')
                ->nullOnDelete();
        });
    }
};
