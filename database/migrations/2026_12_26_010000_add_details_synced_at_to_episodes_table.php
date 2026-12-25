<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('episodes', function (Blueprint $table): void {
            $table->dropIndex(['details_synced_at']);
            $table->dropColumn('details_synced_at');
        });
    }

    public function up(): void
    {
        Schema::table('episodes', function (Blueprint $table): void {
            $table->timestamp('details_synced_at')->nullable()->after('status')->index();
        });
    }
};
