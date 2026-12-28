<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::dropIfExists('anime_source_counts');
    }

    public function up(): void
    {
        Schema::create('anime_source_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('anime_id')->unique()->constrained('animes')->cascadeOnDelete();
            $table->unsignedTinyInteger('ukrainian')->default(0);
            $table->unsignedTinyInteger('wikipedia')->default(0);
            $table->unsignedTinyInteger('ann')->default(0);
            $table->timestamp('counted_at');
        });
    }
};
