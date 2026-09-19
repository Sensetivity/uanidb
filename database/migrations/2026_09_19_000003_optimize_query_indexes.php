<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('seasons', function (Blueprint $table): void {
            $table->index('is_current', 'seasons_is_current_index');
        });

        Schema::table('episodes', function (Blueprint $table): void {
            $table->index('anime_id', 'episodes_anime_id_index');
        });

        Schema::table('anime_producer', function (Blueprint $table): void {
            $table->index('anime_id', 'anime_producer_anime_id_index');
            $table->index('is_main', 'anime_producer_is_main_index');
        });

        Schema::table('anime_person', function (Blueprint $table): void {
            $table->index('anime_id', 'anime_person_anime_id_index');
        });

        Schema::table('anime_licensor', function (Blueprint $table): void {
            $table->index('anime_id', 'anime_licensor_anime_id_index');
        });

        Schema::table('anime_studio', function (Blueprint $table): void {
            $table->index('anime_id', 'anime_studio_anime_id_index');
            $table->index('studio_id', 'anime_studio_studio_id_index');
            $table->index('is_main', 'anime_studio_is_main_index');
            $table->dropIndex('anime_studio_studio_id_is_main_index');
        });

        Schema::table('media', function (Blueprint $table): void {
            $table->dropIndex('media_model_collection_model_id_index');
        });

        Schema::table('user_anime_lists', function (Blueprint $table): void {
            $table->dropIndex('user_anime_lists_status_anime_id_index');
        });

        Schema::table('import_logs', function (Blueprint $table): void {
            $table->index('status', 'import_logs_status_index');
            $table->dropIndex('import_logs_created_at_index');
            $table->dropIndex('import_logs_status_started_anime_index');
        });

        Schema::table('animes', function (Blueprint $table): void {
            $table->dropIndex('animes_deleted_at_created_at_index');
            $table->dropIndex('animes_deleted_at_popularity_index');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('activity_log_created_at_index');
        });
    }

    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->index('created_at', 'activity_log_created_at_index');
        });

        Schema::table('animes', function (Blueprint $table): void {
            $table->index(['deleted_at', 'popularity'], 'animes_deleted_at_popularity_index');
            $table->index(['deleted_at', 'created_at'], 'animes_deleted_at_created_at_index');
        });

        Schema::table('import_logs', function (Blueprint $table): void {
            $table->index(['status', 'started_at', 'anime_id'], 'import_logs_status_started_anime_index');
            $table->index('created_at', 'import_logs_created_at_index');
            $table->dropIndex('import_logs_status_index');
        });

        Schema::table('user_anime_lists', function (Blueprint $table): void {
            $table->index(['status', 'anime_id'], 'user_anime_lists_status_anime_id_index');
        });

        Schema::table('media', function (Blueprint $table): void {
            $table->index(
                ['model_type', 'collection_name', 'model_id'],
                'media_model_collection_model_id_index',
            );
        });

        Schema::table('anime_studio', function (Blueprint $table): void {
            $table->index(['studio_id', 'is_main'], 'anime_studio_studio_id_is_main_index');
            $table->dropIndex('anime_studio_anime_id_index');
            $table->dropIndex('anime_studio_studio_id_index');
            $table->dropIndex('anime_studio_is_main_index');
        });

        Schema::table('anime_licensor', function (Blueprint $table): void {
            $table->dropIndex('anime_licensor_anime_id_index');
        });

        Schema::table('anime_person', function (Blueprint $table): void {
            $table->dropIndex('anime_person_anime_id_index');
        });

        Schema::table('anime_producer', function (Blueprint $table): void {
            $table->dropIndex('anime_producer_anime_id_index');
            $table->dropIndex('anime_producer_is_main_index');
        });

        Schema::table('episodes', function (Blueprint $table): void {
            $table->dropIndex('episodes_anime_id_index');
        });

        Schema::table('seasons', function (Blueprint $table): void {
            $table->dropIndex('seasons_is_current_index');
        });
    }
};
