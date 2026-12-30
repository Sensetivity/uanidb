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
        Schema::dropIfExists('anime_external_ids');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('anime_external_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedTinyInteger('site');
            $table->string('external_id');
            $table->unsignedTinyInteger('source');
            $table->timestamps();

            $table->unique(['anime_id', 'site', 'external_id']);
            $table->index(['site', 'external_id']);
        });
    }
};
