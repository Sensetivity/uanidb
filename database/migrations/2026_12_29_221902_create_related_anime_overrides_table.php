<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('related_anime_overrides');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('related_anime_overrides', function (Blueprint $table) {
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('related_anime_id')->constrained('animes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->primary(['anime_id', 'related_anime_id']);
        });
    }
};
