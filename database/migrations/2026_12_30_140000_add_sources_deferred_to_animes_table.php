<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->dropColumn('sources_deferred');
        });
    }

    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->boolean('sources_deferred')->default(false)->after('sources_collected_at');
        });
    }
};
