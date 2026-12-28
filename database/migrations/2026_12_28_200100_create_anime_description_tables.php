<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::dropIfExists('anime_descriptions');
        Schema::dropIfExists('anime_description_batches');
    }

    public function up(): void
    {
        Schema::create('anime_description_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('anime_descriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('anime_description_batches')->cascadeOnDelete();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->unsignedTinyInteger('status');
            $table->string('stage', 20)->nullable();
            $table->json('sources');
            $table->json('facts')->nullable();
            $table->json('names')->nullable();
            $table->json('conflicts')->nullable();
            $table->text('text')->nullable();
            $table->text('generated_text')->nullable();
            $table->json('problems')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedSmallInteger('rounds')->default(0);
            $table->text('failure_reason')->nullable();
            $table->text('replaced_text')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'anime_id']);
            $table->index(['anime_id', 'status']);
        });
    }
};
