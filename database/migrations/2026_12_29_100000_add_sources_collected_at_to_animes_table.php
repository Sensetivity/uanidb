<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    /** AnimeTypeEnum::UNKNOWN */
    private const UNKNOWN_TYPE = 99;

    public function down(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->dropColumn('sources_collected_at');
        });
    }

    /**
     * Sources of the existing catalogue are collected by hand. Records that are not imported yet stay empty.
     */
    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->timestamp('sources_collected_at')->nullable()->after('last_synced_at');
        });

        DB::table('animes')
            ->where(fn ($query) => $query->whereNotNull('last_synced_at')->orWhere('type', '!=', self::UNKNOWN_TYPE))
            ->update(['sources_collected_at' => now()]);
    }
};
