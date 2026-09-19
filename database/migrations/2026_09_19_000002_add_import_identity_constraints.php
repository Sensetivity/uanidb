<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('promotion_videos', function (Blueprint $table): void {
            $table->index('anime_id', 'promotion_videos_anime_id_index');
            $table->dropUnique('promotion_videos_anime_id_video_url_unique');
        });

        Schema::table('anime_external_links', function (Blueprint $table): void {
            $table->index('anime_id', 'anime_external_links_anime_id_index');
            $table->dropUnique('anime_external_links_anime_id_url_unique');
        });

        Schema::table('themes', function (Blueprint $table): void {
            $table->dropUnique('themes_mal_title_unique');
        });

        Schema::table('genres', function (Blueprint $table): void {
            $table->dropUnique('genres_mal_title_unique');
        });

        Schema::table('studios', function (Blueprint $table): void {
            $table->index('mal_id', 'studios_mal_id_index');
            $table->dropUnique('studios_mal_id_unique');
        });

        Schema::table('people', function (Blueprint $table): void {
            $table->index('mal_id', 'people_mal_id_index');
            $table->dropUnique('people_mal_id_unique');
        });

        Schema::table('characters', function (Blueprint $table): void {
            $table->index('mal_id', 'characters_mal_id_index');
            $table->dropUnique('characters_mal_id_unique');
        });
    }

    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->unique('mal_id', 'characters_mal_id_unique');
            $table->dropIndex('characters_mal_id_index');
        });

        Schema::table('people', function (Blueprint $table): void {
            $table->unique('mal_id', 'people_mal_id_unique');
            $table->dropIndex('people_mal_id_index');
        });

        Schema::table('studios', function (Blueprint $table): void {
            $table->unique('mal_id', 'studios_mal_id_unique');
            $table->dropIndex('studios_mal_id_index');
        });

        Schema::table('genres', function (Blueprint $table): void {
            $table->unique('mal_title', 'genres_mal_title_unique');
        });

        Schema::table('themes', function (Blueprint $table): void {
            $table->unique('mal_title', 'themes_mal_title_unique');
        });

        Schema::table('anime_external_links', function (Blueprint $table): void {
            $table->unique(['anime_id', 'url'], 'anime_external_links_anime_id_url_unique');
            $table->dropIndex('anime_external_links_anime_id_index');
        });

        Schema::table('promotion_videos', function (Blueprint $table): void {
            $table->unique(['anime_id', 'video_url'], 'promotion_videos_anime_id_video_url_unique');
            $table->dropIndex('promotion_videos_anime_id_index');
        });
    }
};
